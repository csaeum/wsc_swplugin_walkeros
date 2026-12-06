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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Server;

use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;
use WSC\WSCPluginSWWalkerOS\Server\ConsentSource;

class ConsentSourceTest extends TestCase
{
    /**
     * @param array<string, mixed> $state
     */
    private function source(array $state): ConsentSource
    {
        $reader = new class ($state) {
            /**
             * @param array<string, mixed> $state
             */
            public function __construct(private readonly array $state)
            {
            }

            public function read(Request $request, SalesChannelContext $context): object
            {
                $state = $this->state;

                return new class ($state) {
                    /**
                     * @param array<string, mixed> $state
                     */
                    public function __construct(private readonly array $state)
                    {
                    }

                    /**
                     * @return array<string, mixed>
                     */
                    public function toArray(): array
                    {
                        return $this->state;
                    }
                };
            }
        };

        return new ConsentSource($reader);
    }

    private function read(ConsentSource $source): ?array
    {
        return $source->read(new Request(), $this->createMock(SalesChannelContext::class));
    }

    public function testWithoutCookiePluginThereIsNoConsent(): void
    {
        static::assertNull($this->read(new ConsentSource()));
        static::assertNull($this->read(new ConsentSource(new \stdClass())));
    }

    public function testUndecidedGivesNoConsent(): void
    {
        static::assertNull($this->read($this->source(['decided' => false, 'categories' => ['analytics' => true], 'services' => []])));
    }

    public function testAnalyticsNeedsCategoryAndServiceNotRefused(): void
    {
        $base = ['decided' => true, 'consentId' => 'c-1', 'consentTimestamp' => 't'];

        $yes = $this->read($this->source($base + ['categories' => ['analytics' => true, 'marketing' => false], 'services' => ['walkeros' => true]]));
        static::assertSame(['analytics' => true, 'marketing' => false, 'consentId' => 'c-1', 'consentTimestamp' => 't'], $yes);

        $refused = $this->read($this->source($base + ['categories' => ['analytics' => true], 'services' => ['walkeros' => false]]));
        static::assertFalse($refused['analytics'] ?? true);

        // Dienst nicht im Banner (fehlt): die Kategorie entscheidet, wie im Browser
        $missing = $this->read($this->source($base + ['categories' => ['analytics' => true], 'services' => []]));
        static::assertTrue($missing['analytics'] ?? false);
    }

    public function testMarketingFollowsCategory(): void
    {
        $result = $this->read($this->source(['decided' => true, 'categories' => ['analytics' => false, 'marketing' => true], 'services' => []]));

        static::assertFalse($result['analytics'] ?? true);
        static::assertTrue($result['marketing'] ?? false);
        static::assertNotNull($result);
        static::assertNull($result['consentId']);
    }
}
