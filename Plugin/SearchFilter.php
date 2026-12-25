<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Elasticsearch\ElasticAdapter\SearchAdapter\Mapper;

class SearchFilter
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterBuildQuery(Mapper $subject, array $result): array
    {
        return $this->apply($result, false);
    }

    public function afterBuildSearchRequest(object $subject, array $result, object $request): array
    {
        $index = (string)$request->getIndex();
        if (!preg_match('/(?:^|_)catalog_(category|product)(?:_|$)/', $index, $match)) {
            return $result;
        }
        return $this->apply(['body' => $result], $match[1] === 'category')['body'];
    }

    private function apply(array $result, bool $categories): array
    {
        [$include, $ids] = $this->access->filter($categories);
        if (!$include && !$ids) {
            return $result;
        }
        $filter = [];
        foreach (array_chunk($ids, 10000) as $chunk) {
            $filter[] = ['ids' => ['values' => array_map('strval', $chunk)]];
        }
        $bool = [];
        if (!empty($result['body']['query'])) {
            $bool['must'] = [$result['body']['query']];
        }
        if ($include) {
            $bool['filter'] = $filter
                ? [['bool' => ['should' => $filter, 'minimum_should_match' => 1]]]
                : [['match_none' => new \stdClass()]];
        } else {
            $bool['must_not'] = $filter;
        }
        $result['body']['query'] = ['bool' => $bool];
        return $result;
    }
}
