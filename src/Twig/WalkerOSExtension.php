<?php

declare(strict_types=1);

/*
 * This file is part of wsc_swplugin_walkeros.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\WSCPluginSWWalkerOS\Twig;

use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\WSCPluginSWWalkerOS\Account\PendingAccountEvents;
use WSC\WSCPluginSWWalkerOS\Service\StorefrontProductCategories;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;
use WSC\WSCPluginSWWalkerOS\Tagging\AttributeBuilder;
use WSC\WSCPluginSWWalkerOS\Tagging\PageType;

/**
 * Twig-Funktionen für Templates. Ist das Tagging für den Verkaufskanal aus, geben sie nichts aus,
 * das HTML ist dann identisch mit dem ohne Plugin. Ungültige Eingaben werden protokolliert und
 * ergeben ebenfalls nichts, die Storefront bricht deshalb nie wegen des Taggings.
 */
class WalkerOSExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaggingSettings $settings,
        private readonly RequestStack $requestStack,
        private readonly AttributeBuilder $attributes,
        private readonly LoggerInterface $logger,
        private readonly PendingAccountEvents $account,
        private readonly ?StorefrontProductCategories $categories = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_elb_walker_url', $this->walkerUrl(...)),
            new TwigFunction('wsc_elb_ga4_id', $this->ga4MeasurementId(...)),
            new TwigFunction('wsc_elb_page_type', PageType::fromRoute(...)),
            new TwigFunction('wsc_elb_globals', $this->globals(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_elb_event', $this->eventEnabled(...)),
            new TwigFunction('wsc_elb_content_events', $this->contentEvents(...)),
            new TwigFunction('wsc_elb_value', $this->globalsValue(...)),
            new TwigFunction('wsc_elb_globals_value', $this->globalsValue(...)),
            new TwigFunction('wsc_elb_context', $this->context(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_elb_entity', $this->entity(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_elb_action', $this->action(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_elb_category', $this->category(...)),
            new TwigFunction('wsc_elb_account', $this->accountMarkers(...), ['is_safe' => ['html']]),
        ];
    }

    /**
     * Adresse von walker.js für den aktuellen Verkaufskanal, leer wenn nichts ausgegeben werden soll.
     */
    public function walkerUrl(): string
    {
        // Seiten mit Geheimnis oder Personenbezug in der URL: weder walker.js noch das Warenkorb-Skript laden.
        // Die Hauptanfrage zählt mit: bei einer internen Weiterleitung (forwardToRoute) ist die aktuelle Route
        // eine andere, die Adresse im Browser behält aber Route und Query der Hauptanfrage.
        foreach ([$this->requestStack->getMainRequest(), $this->requestStack->getCurrentRequest()] as $request) {
            $route = $request?->attributes->get('_route');
            if (null !== $request && (PageType::isSensitive(\is_string($route) ? $route : null) || PageType::hasSensitiveQuery($request->query->all()))) {
                return '';
            }
        }

        return $this->settings->walkerUrl($this->salesChannelId()) ?? '';
    }

    /**
     * GA4-Mess-ID für den aktuellen Verkaufskanal, leer wenn GA4 nicht bedient wird.
     */
    public function ga4MeasurementId(): string
    {
        return $this->settings->ga4MeasurementId($this->salesChannelId()) ?? '';
    }

    /**
     * Seitenweite Angaben (data-elbglobals), einmal pro Seite.
     *
     * @param array<string, mixed> $globals
     */
    public function globals(array $globals): string
    {
        return $this->guard(fn (): string => $this->attributes->globals($globals));
    }

    /**
     * Ist das Ereignis (Schlüssel aus docs/events.md, z. B. "product_view") für den Verkaufskanal eingeschaltet?
     */
    public function eventEnabled(string $event): bool
    {
        return $this->settings->isEventEnabled($event, $this->salesChannelId());
    }

    /**
     * Eingeschaltete Inhalts-Ereignisse als kommagetrennte Liste für das Skript walkeros-content.js.
     */
    public function contentEvents(): string
    {
        return implode(',', $this->settings->enabledContentEvents($this->salesChannelId()));
    }

    /**
     * Wie globals(), aber nur der Wert ohne Attributnamen und ohne HTML-Escaping. Im Template in ein selbst gesetztes,
     * in Anführungszeichen stehendes Attribut schreiben; Twig escaped dann.
     *
     * @param array<string, mixed> $globals
     */
    public function globalsValue(array $globals): string
    {
        return $this->guard(fn (): string => $this->attributes->globalsValue($globals));
    }

    /**
     * Angaben nur für das Element und seine Kinder (data-elbcontext), z. B. Liste oder Slider.
     *
     * @param array<string, mixed> $context
     */
    public function context(array $context): string
    {
        return $this->guard(fn (): string => $this->attributes->context($context));
    }

    /**
     * @param array<string, mixed> $data
     */
    public function entity(string $entity, array $data = []): string
    {
        return $this->guard(fn (): string => $this->attributes->entity($entity, $data));
    }

    /**
     * Hidden elements for the pending "user login" / "user signup" events, each emitted once. Without tagging the
     * session entries stay untouched, so the markers appear as soon as tagging is on.
     */
    public function accountMarkers(): string
    {
        if (!$this->settings->isEnabled($this->salesChannelId())) {
            return '';
        }

        $html = '';
        foreach ($this->account->consume() as $action) {
            $html .= '<div hidden ' . $this->guard(fn (): string => $this->attributes->entity('user', ['method' => 'password']) . ' ' . $this->attributes->action('load:' . $action)) . '></div>';
        }

        return $html;
    }

    /**
     * Category name of a product box, line item or order item for the product markers (#18), same rule as the server
     * event. Takes a product or a line item (its payload holds the product id and the category ids). Null when
     * tagging is off, there is no sales channel context or no category fits; never throws into the template.
     */
    public function category(mixed $subject): ?string
    {
        if (null === $this->categories || !$this->settings->isEnabled($this->salesChannelId())) {
            return null;
        }
        $context = $this->requestStack->getCurrentRequest()?->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT);
        if (!$context instanceof SalesChannelContext) {
            return null;
        }

        if ($subject instanceof ProductEntity) {
            $productId = $subject->getId();
            $parentId = $subject->getParentId();
            $categoryIds = $subject->getCategoryIds() ?? [];
        } elseif (\is_object($subject) && method_exists($subject, 'getPayload')) {
            $payload = $subject->getPayload();
            $payload = \is_array($payload) ? $payload : [];
            $productId = $payload['productId'] ?? null;
            $parentId = $payload['parentId'] ?? null;
            $categoryIds = $payload['categoryIds'] ?? [];
        } else {
            return null;
        }
        if (!\is_string($productId) || '' === $productId || !\is_array($categoryIds)) {
            return null;
        }

        try {
            return $this->categories->nameOf(
                $productId,
                \is_string($parentId) ? $parentId : null,
                array_values(array_filter($categoryIds, '\is_string')),
                $context->getSalesChannelId(),
                $context->getSalesChannel()->getNavigationCategoryId(),
                $context->getContext(),
            );
        } catch (\Throwable $e) {
            $this->logger->warning('WSC WalkerOS: Kategorie nicht ermittelt. ' . $e->getMessage());

            return null;
        }
    }

    public function action(string $actions): string
    {
        return $this->guard(fn (): string => $this->attributes->action($actions));
    }

    /**
     * @param callable(): string $render
     */
    private function guard(callable $render): string
    {
        if (!$this->settings->isEnabled($this->salesChannelId())) {
            return '';
        }

        try {
            return $render();
        } catch (\InvalidArgumentException $e) {
            $this->logger->warning('WSC WalkerOS: Attribute nicht ausgegeben. ' . $e->getMessage());

            return '';
        }
    }

    private function salesChannelId(): ?string
    {
        $id = $this->requestStack->getCurrentRequest()?->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID);

        return \is_string($id) ? $id : null;
    }
}
