"""A bounded open-loop scheduler. Elapsed time starts at the intended arrival."""
import http.client
import itertools
import random
import threading
import time
from concurrent.futures import ThreadPoolExecutor

from checks import validate

WEIGHTS = {"product": 24, "category": 16, "search": 14, "products": 16, "cards": 16, "cart": 14}


def cart_plan(cases, count):
    """Rotate authenticated carts equally. The changing buyer sits out the sustained stage."""
    carts = [case for case in cases if case.route == "cart"]
    if not carts or any(case.persona == "guest" for case in carts):
        raise ValueError("An authenticated cart workload is required.")
    return list(itertools.islice(itertools.cycle(carts), count))


def playlist(cases, count, seed):
    groups = {route: [] for route in WEIGHTS}
    for case in cases:
        # Direct denials have a different rendering path. Exercise those in the
        # negative probes and the stress stage, outside the paired comparison.
        if case.route in groups and (case.route != "product" or case.persona in ("north", "guest")):
            groups[case.route].append(case)
    if not all(groups.values()):
        raise ValueError("At least one scenario is required for each measured route.")
    rng = random.Random(seed)
    rotations = {k: itertools.cycle(v) for k, v in groups.items()}
    sequence = []
    while len(sequence) < count:
        block = [name for name, weight in WEIGHTS.items() for _ in range(weight)]
        rng.shuffle(block)
        sequence.extend(next(rotations[name]) for name in block)
    return sequence[:count]


def sample(store, case, start, intended, sequence, drop=False):
    begin = time.monotonic()
    status, cache, error = 0, "UNKNOWN", ""
    if drop:
        error = "dropped"
        end = begin
    else:
        try:
            status, headers, body = store.request(case)
            end = time.monotonic()
            value = headers.get("x-magento-cache-debug", "").upper()
            if value in ("HIT", "MISS", "BYPASS"):
                cache = value
            try:
                validate(case.kind, status, headers, body, case.expected)
            except ValueError as problem:
                error = str(problem)
        except (OSError, http.client.HTTPException):
            end = time.monotonic()
            error = "transport"
        except (UnicodeError, ValueError):
            end = time.monotonic()
            error = "invalid response"
    return {"seq": sequence, "offset_s": round(intended - start, 6), "route": case.route,
            "persona": case.persona, "status": status, "cache": cache, "error": error,
            "late_ms": max(0, (begin - intended) * 1000), "ms": (end - intended) * 1000 if not drop else 0}


def run_phase(store, sequence, rate, workers):
    if not sequence or rate <= 0 or workers < 1:
        raise ValueError("A nonempty schedule, positive rate and worker count are required.")
    slots = threading.BoundedSemaphore(workers)
    lock = threading.Lock()
    active = peak = 0
    rows = [None] * len(sequence)

    def work(i, case, planned):
        nonlocal active, peak
        with lock:
            active += 1
            peak = max(active, peak)
        try:
            rows[i] = sample(store, case, start, planned, i)
        finally:
            with lock:
                active -= 1
            slots.release()

    with ThreadPoolExecutor(max_workers=workers) as pool:
        start = time.monotonic()
        for i, case in enumerate(sequence):
            planned = start + i / rate
            remaining = planned - time.monotonic()
            if remaining > 0:
                time.sleep(remaining)
            if slots.acquire(blocking=False):
                pool.submit(work, i, case, planned)
            else:
                rows[i] = sample(store, case, start, planned, i, drop=True)
    elapsed = max(len(sequence) / rate, time.monotonic() - start)
    if any(row is None for row in rows):
        raise RuntimeError("Measurement worker failed.")
    return rows, elapsed, peak
