<?php

declare(strict_types=1);

/*
 * This file is part of WSC Shopware WalkerOS Plugin.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\WSCPluginSWWalkerOS\Tagging;

/**
 * Baut walkerOS-Attribute (data-elb, data-elb-<entity>, data-elbaction, data-elbglobals).
 *
 * Reine Textlogik ohne Abhängigkeiten. Werte werden zweifach geschützt: erst für die
 * walkerOS-Syntax (Trennzeichen ";" und "'" sowie "\" bekommen einen Backslash), dann für
 * HTML. Ungültige Eingaben lösen eine InvalidArgumentException aus.
 */
final class AttributeBuilder
{
    private const NAME_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]*$/';

    /**
     * Trigger von walker.js, optional mit Parameter: scroll(75), wait(10000), pulse(15000).
     */
    private const ACTION_PATTERN = '/^(?:load|click|impression|visible|hover|submit|scroll(?:\(\d{1,3}\))?|wait(?:\(\d{1,6}\))?|pulse(?:\(\d{1,6}\))?)(?::[A-Za-z][A-Za-z0-9_-]*)?$/';

    /**
     * @param array<string, mixed> $data
     */
    public function entity(string $entity, array $data = []): string
    {
        return $this->toHtml($this->entityAttributes($entity, $data));
    }

    /**
     * Die Attribute einer Entität als Name => Wert, Werte nur für walkerOS geschützt (nicht für HTML).
     * Für Code, der Attribute über das DOM setzt; das DOM escaped beim Ausgeben selbst.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    public function entityAttributes(string $entity, array $data = []): array
    {
        $this->assertName($entity, 'entity');

        $attributes = ['data-elb' => $entity];
        $encoded = $this->encodePairs($data);
        if ('' !== $encoded) {
            $attributes['data-elb-' . $entity] = $encoded;
        }

        return $attributes;
    }

    /**
     * Eine oder mehrere Aktionen, getrennt durch ";": "click", "load:view" oder "visible:view;click:open".
     */
    public function action(string $actions): string
    {
        return $this->toHtml(['data-elbaction' => $this->actionValue($actions)]);
    }

    /**
     * Wert für data-elbaction, nur geprüft und normalisiert (nicht für HTML geschützt).
     */
    public function actionValue(string $actions): string
    {
        $parts = \array_map('trim', \explode(';', $actions));
        foreach ($parts as $part) {
            if (1 !== \preg_match(self::ACTION_PATTERN, $part)) {
                throw new \InvalidArgumentException(\sprintf('Invalid walkerOS action "%s".', $part));
            }
        }

        return \implode(';', $parts);
    }

    /**
     * Angaben, die nur innerhalb des Elements gelten (z. B. Liste, Slider). Leer, wenn es keine Werte gibt.
     *
     * @param array<string, mixed> $context
     */
    public function context(array $context): string
    {
        $encoded = $this->encodePairs($context);

        return '' === $encoded ? '' : $this->toHtml(['data-elbcontext' => $encoded]);
    }

    /**
     * Seitenweite Angaben, die jedes Event mitbringt. Leer, wenn es keine Werte gibt.
     *
     * @param array<string, mixed> $globals
     */
    public function globals(array $globals): string
    {
        $encoded = $this->encodePairs($globals);

        return '' === $encoded ? '' : $this->toHtml(['data-elbglobals' => $encoded]);
    }

    /**
     * Nur der walkerOS-Wert für data-elbglobals, ohne HTML-Escaping. Für Templates, die das Attribut selbst in
     * Anführungszeichen setzen und Twig escapen lassen. Leer, wenn es keine Werte gibt.
     *
     * @param array<string, mixed> $globals
     */
    public function globalsValue(array $globals): string
    {
        return $this->encodePairs($globals);
    }

    /**
     * @param array<string, string> $attributes
     */
    private function toHtml(array $attributes): string
    {
        $html = [];
        foreach ($attributes as $name => $value) {
            // The entity name is validated, so it is safe in the attribute name and value
            $html[] = \sprintf('%s="%s"', $name, $this->escapeHtml($value));
        }

        return \implode(' ', $html);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function encodePairs(array $data): string
    {
        $pairs = [];
        foreach ($data as $key => $value) {
            $key = (string) $key;
            $this->assertName($key, 'key');

            if (null === $value) {
                continue;
            }

            if (\is_array($value)) {
                if (!\array_is_list($value)) {
                    throw new \InvalidArgumentException(\sprintf('Value of "%s" must be a scalar or a list.', $key));
                }
                foreach ($value as $item) {
                    if (null !== $item) {
                        $pairs[] = $key . '[]:' . $this->encodeValue($item);
                    }
                }

                continue;
            }

            $pairs[] = $key . ':' . $this->encodeValue($value);
        }

        return \implode(';', $pairs);
    }

    private function encodeValue(mixed $value): string
    {
        if (\is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (\is_int($value)) {
            return (string) $value;
        }

        if (\is_float($value)) {
            if (!\is_finite($value)) {
                throw new \InvalidArgumentException('Value must be a finite number.');
            }

            // Locale-independent, decimal point, no thousands separator
            return \rtrim(\rtrim(\sprintf('%.10F', $value), '0'), '.');
        }

        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Unsupported value type "%s".', \get_debug_type($value)));
        }

        // Line breaks and control characters would break the attribute and the key:value syntax
        $value = (string) \preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);

        return \strtr($value, ['\\' => '\\\\', ';' => '\;', "'" => "\\'"]);
    }

    private function assertName(string $name, string $what): void
    {
        if (1 !== \preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException(\sprintf('Invalid walkerOS %s "%s".', $what, $name));
        }
    }

    private function escapeHtml(string $value): string
    {
        return \htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
