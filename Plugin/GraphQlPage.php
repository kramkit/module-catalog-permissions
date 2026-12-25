<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Customer\Model\Group;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\IdentifierInterface;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http;

/** Preserve native GraphQL cache eligibility and tags. Separate authenticated responses by verified identity. */
class GraphQlPage
{
    public function __construct(
        private readonly Access $access,
        private readonly Request $request,
        private readonly UserContextInterface $user,
        private readonly Context $context
    ) {
    }

    public function aroundLoad(Kernel $subject, callable $proceed)
    {
        if ($this->restricted()) {
            if (!$this->eligible()) {
                return false;
            }
            // Magento sets this during customer resolution. Set the same verified value
            // before lookup so the native vary string matches the one used at save.
            if ((int)$this->user->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER) {
                $this->context->setValue(
                    CustomerContext::CONTEXT_GROUP, (string)$this->access->group(), Group::NOT_LOGGED_IN_ID
                );
            }
        }
        return $proceed();
    }

    public function beforeProcess(Kernel $subject, Http $response): void
    {
        if (!$this->restricted()) {
            return;
        }
        if (!$this->eligible() || (int)$response->getHttpResponseCode() !== 200) {
            $response->setNoCacheHeaders();
            return;
        }
        $header = $response->getHeader('Cache-Control');
        if ($header && str_contains((string)$header->getFieldValue(), 'public')) {
            $payload = json_decode((string)$response->getContent(), true);
            if (!is_array($payload['data'] ?? null) || array_key_exists('errors', $payload)) {
                $response->setNoCacheHeaders();
            }
        }
    }

    public function afterGetValue(IdentifierInterface $subject, string $result): string
    {
        if (!$this->restricted()) {
            return $result;
        }
        // Use the entire URI as well as Magento's identifier. Normalized URL parameters
        // or a client-provided vary cookie must never replace the actual query or buyer.
        return hash('sha256', json_encode([
            'kkcp_graphql_v1', $result, $this->request->getUriString(),
            $this->request->getHeader('Store'), $this->request->getHeader('Content-Currency'),
            (int)$this->user->getUserType(), (int)$this->user->getUserId(), $this->access->cacheVariation()
        ], JSON_THROW_ON_ERROR));
    }

    private function restricted(): bool
    {
        return $this->access->hasStoreRules($this->access->storeId());
    }

    private function eligible(): bool
    {
        if (!$this->request->isGet() || (string)$this->request->getContent() !== '') {
            return false;
        }
        return match ((int)$this->user->getUserType()) {
            UserContextInterface::USER_TYPE_CUSTOMER => (int)$this->user->getUserId() > 0,
            UserContextInterface::USER_TYPE_GUEST => !$this->request->getHeader('Authorization'),
            default => false,
        };
    }
}
