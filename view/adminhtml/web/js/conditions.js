define([], function () {
    'use strict';

    function control(element, role) {
        return element.querySelector('[data-role="' + role + '"]');
    }

    function selectValue(select, value) {
        if (typeof value !== 'string' || value === '') {
            return;
        }

        // Preserve a saved selection when its attribute is no longer available.
        if (!Array.from(select.options).some(function (option) {
            return option.value === value;
        })) {
            select.add(new Option(value, value));
        }
        select.value = value;
    }

    return function (builder) {
        var output = control(builder, 'tree-value'),
            editor = control(builder, 'tree-editor'),
            error = control(builder, 'tree-error'),
            limit = control(builder, 'tree-limit'),
            groupTemplate = control(builder, 'group-template'),
            conditionTemplate = control(builder, 'condition-template'),
            readOnly = builder.closest('fieldset').disabled,
            root;

        function readNode(node) {
            if (node.classList.contains('kcp-condition-group')) {
                return {
                    join: control(node, 'join').value,
                    items: Array.from(control(node, 'items').children).map(readNode)
                };
            }

            return {
                field: control(node, 'field').value,
                op: control(node, 'operator').value,
                value: control(node, 'value').value
            };
        }

        function sync() {
            if (!readOnly) {
                output.value = JSON.stringify(readNode(root));
                limit.hidden = editor.querySelectorAll('.kcp-condition-group, .kcp-condition-row').length <= 64;
            }
        }

        function addCondition(container, condition) {
            var element = conditionTemplate.content.firstElementChild.cloneNode(true),
                value = control(element, 'value');

            selectValue(control(element, 'field'), condition.field);
            selectValue(control(element, 'operator'), condition.op);
            value.value = condition.value ?? '';
            control(element, 'remove-condition').addEventListener('click', function () {
                element.remove();
                sync();
            });
            container.append(element);

            return element;
        }

        function addGroup(container, group, depth) {
            var element = groupTemplate.content.firstElementChild.cloneNode(true),
                items = control(element, 'items'),
                add = control(element, 'add-group'),
                remove = control(element, 'remove-group');

            selectValue(control(element, 'join'), group.join);
            remove.hidden = depth === 0;
            add.hidden = depth >= 5;
            control(element, 'add-condition').addEventListener('click', function () {
                if (!limit.hidden) {
                    return;
                }
                control(addCondition(items, {}), 'field').focus();
                sync();
            });
            add.addEventListener('click', function () {
                if (!limit.hidden) {
                    return;
                }
                control(addGroup(items, {items: []}, depth + 1), 'join').focus();
                sync();
            });
            remove.addEventListener('click', function () {
                element.remove();
                sync();
            });
            group.items.forEach(function (item) {
                if (item && Array.isArray(item.items) && depth < 8) {
                    addGroup(items, item, depth + 1);
                } else if (item && typeof item.field === 'string') {
                    addCondition(items, item);
                } else {
                    throw new Error('Invalid condition');
                }
            });
            container.append(element);

            return element;
        }

        function render(tree) {
            root = addGroup(editor, tree, 0);
            error.hidden = true;
            limit.hidden = editor.querySelectorAll('.kcp-condition-group, .kcp-condition-row').length <= 64;
        }

        try {
            var tree = JSON.parse(output.value || '[]');

            if (Array.isArray(tree) && tree.length === 0) {
                tree = {items: []};
            }
            render(tree);
        } catch (exception) {
            error.hidden = false;
            control(builder, 'reset-tree').addEventListener('click', function () {
                render({items: []});
                sync();
                control(root, 'join').focus();
            });
        }
        editor.addEventListener('input', sync);
        editor.addEventListener('change', sync);
    };
});
