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

namespace WSC\WSCPluginSWWalkerOS\Server;

use Symfony\Component\HttpFoundation\Request;

/**
 * Was der Server später, wenn der Besucher nicht mehr im Request ist (Queue-Worker), für das
 * Event braucht: Einwilligung, Geräte-Kennung und Klick-Kennungen. Wird einmal beim Bestellabschluss
 * als Custom Field der Bestellung gespeichert. Kein Name, keine E-Mail, keine Adresse. Nach dem
 * Versand (withSent) oder nach Ablauf der Aufbewahrungsfrist (withExpired, CleanupOrderContextTaskHandler)
 * werden Geräte-, Browser-, IP- und Klick-Angaben gelöscht.
 */
final class OrderContext
{
    public const FIELD = 'wsc_walkeros';

    private const COOKIE_PATTERN = '/^[A-Za-z0-9._-]{1,255}$/';

    public function __construct(
        public readonly bool $analytics,
        public readonly bool $marketing,
        public readonly ?string $consentId,
        public readonly ?string $consentTimestamp,
        public readonly ?string $deviceId,
        public readonly ?string $userAgent,
        public readonly ?string $ip,
        public readonly ?string $fbp,
        public readonly ?string $fbc,
        public readonly ?string $epik,
        public readonly int $createdAt,
        public readonly ?int $sentAt = null,
        public readonly ?int $expiredAt = null,
        public readonly ?string $siteUrl = null,
    ) {
    }

    /**
     * @param array{analytics: bool, marketing: bool, consentId: ?string, consentTimestamp: ?string} $consent
     */
    public static function fromRequest(Request $request, array $consent, int $now): self
    {
        $analytics = $consent['analytics'];
        $marketing = $consent['marketing'];
        $tracking = $analytics || $marketing;
        $ip = $request->getClientIp();

        return new self(
            $analytics,
            $marketing,
            $consent['consentId'],
            $consent['consentTimestamp'],
            $tracking ? self::cookie($request->cookies->get('elbDeviceId')) : null,
            $tracking ? self::userAgent($request->headers->get('User-Agent')) : null,
            $tracking && null !== $ip && false !== filter_var($ip, \FILTER_VALIDATE_IP) ? $ip : null,
            $marketing ? self::cookie($request->cookies->get('_fbp')) : null,
            $marketing ? self::cookie($request->cookies->get('_fbc')) : null,
            $marketing ? self::cookie($request->cookies->get('_epik')) : null,
            $now,
            null,
            null,
            self::origin($request->getSchemeAndHttpHost()),
        );
    }

    /**
     * Liest den gespeicherten Wert. Fehlt etwas oder hat es die falsche Form, gibt es keinen Kontext
     * (dann wird nichts gesendet).
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data) || !\is_bool($data['analytics'] ?? null) || !\is_bool($data['marketing'] ?? null) || !\is_int($data['createdAt'] ?? null)) {
            return null;
        }

        return new self(
            $data['analytics'],
            $data['marketing'],
            self::text($data['consentId'] ?? null),
            self::text($data['consentTimestamp'] ?? null),
            self::text($data['deviceId'] ?? null),
            self::text($data['userAgent'] ?? null),
            self::text($data['ip'] ?? null),
            self::text($data['fbp'] ?? null),
            self::text($data['fbc'] ?? null),
            self::text($data['epik'] ?? null),
            $data['createdAt'],
            \is_int($data['sentAt'] ?? null) ? $data['sentAt'] : null,
            \is_int($data['expiredAt'] ?? null) ? $data['expiredAt'] : null,
            self::origin($data['siteUrl'] ?? null),
        );
    }

    public function allowsTracking(): bool
    {
        return $this->analytics || $this->marketing;
    }

    public function isSent(): bool
    {
        return null !== $this->sentAt;
    }

    public function isExpired(): bool
    {
        return null !== $this->expiredAt;
    }

    /**
     * Die Bestellung wurde in der Aufbewahrungsfrist nicht gesendet: Geräte-, Browser-, IP- und Klick-Angaben
     * werden gelöscht, Einwilligung, Nachweis und Zeitpunkt bleiben. Danach sendet der Serverweg nichts mehr (isExpired).
     */
    public function withExpired(int $now): self
    {
        return new self($this->analytics, $this->marketing, $this->consentId, $this->consentTimestamp, null, null, null, null, null, null, $this->createdAt, $this->sentAt, $now, $this->siteUrl);
    }

    /**
     * Nach dem Versand bleiben nur Einwilligung, Nachweis und Zeitpunkt. Geräte-, Browser-, IP- und
     * Klick-Angaben werden nicht länger gebraucht.
     */
    public function withSent(int $now): self
    {
        return new self($this->analytics, $this->marketing, $this->consentId, $this->consentTimestamp, null, null, null, null, null, null, $this->createdAt, $now, null, $this->siteUrl);
    }

    /**
     * @return array<string, bool|int|string>
     */
    public function toArray(): array
    {
        return array_filter([
            'analytics' => $this->analytics,
            'marketing' => $this->marketing,
            'consentId' => $this->consentId,
            'consentTimestamp' => $this->consentTimestamp,
            'deviceId' => $this->deviceId,
            'userAgent' => $this->userAgent,
            'ip' => $this->ip,
            'fbp' => $this->fbp,
            'fbc' => $this->fbc,
            'epik' => $this->epik,
            'createdAt' => $this->createdAt,
            'sentAt' => $this->sentAt,
            'expiredAt' => $this->expiredAt,
            'siteUrl' => $this->siteUrl,
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * Schema und Host der Website, auf der bestellt wurde (ohne Pfad), z. B. "https://shop.example.com". Der Stack
     * wählt damit die Matomo-Site des Kaufs. Alles andere als http(s) mit Host gibt null.
     */
    private static function origin(mixed $value): ?string
    {
        $parts = \is_string($value) ? parse_url($value) : false;
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host']) || !\in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user'])) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function text(mixed $value): ?string
    {
        return \is_string($value) && '' !== $value ? $value : null;
    }

    private static function cookie(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match(self::COOKIE_PATTERN, $value) ? $value : null;
    }

    /**
     * Der Browser-String wie gesendet, ohne Steuerzeichen, auf 255 Zeichen gekürzt.
     */
    private static function userAgent(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $value));

        return '' === $clean ? null : mb_substr($clean, 0, 255);
    }
}
