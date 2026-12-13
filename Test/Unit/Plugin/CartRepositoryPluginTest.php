<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Plugin;

use GlsPoland\Shipping\Plugin\CartRepositoryPlugin;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartExtensionFactory;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

/**
 * The plugin must never reject parcel shop data: values come from GLS (formats not documented here)
 * and are re-saved from the DB on every cart save, so a rejection would block checkout.
 */
class CartRepositoryPluginTest extends TestCase
{
    private const VALID = [
        'gls_poland_parcel_shop_id' => 'PL12345',
        'gls_poland_parcel_shop_name1' => 'Kiosk Ruch',
        'gls_poland_parcel_shop_name2' => '',
        'gls_poland_parcel_shop_name3' => null,
        'gls_poland_parcel_shop_country' => 'PL',
        'gls_poland_parcel_shop_zipcode' => '00-950',
        'gls_poland_parcel_shop_city' => 'Warszawa',
        'gls_poland_parcel_shop_street' => 'Marszałkowska 1',
    ];

    /** @var array<string, mixed> Data written to the cart */
    private array $savedData = [];

    /**
     * Run beforeSave with the given extension attribute values.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function save(array $values): array
    {
        // The generated CartExtension may predate this module's attributes, so use a stub with the getters.
        $extension = new class($values) {
            /** @var array<string, mixed> */
            private array $values;

            /**
             * @param array<string, mixed> $values
             */
            public function __construct(array $values)
            {
                $this->values = $values;
            }

            /**
             * @param string $method
             * @param array $args
             * @return mixed
             */
            public function __call(string $method, array $args)
            {
                $key = strtolower((string)preg_replace('/(?<!^)[A-Z]/', '_$0', substr($method, 3)));

                return $this->values[$key] ?? null;
            }
        };

        $cart = $this->createMock(Quote::class);
        $cart->method('getExtensionAttributes')->willReturn($extension);
        $cart->method('setData')->willReturnCallback(function ($key, $value = null) use ($cart) {
            $this->savedData[$key] = $value;

            return $cart;
        });

        $this->savedData = [];
        $plugin = new CartRepositoryPlugin($this->createMock(CartExtensionFactory::class));
        $plugin->beforeSave($this->createMock(CartRepositoryInterface::class), $cart);

        ksort($this->savedData);

        return $this->savedData;
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private static function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }

    /**
     * @return void
     */
    public function testValidValuesAreStoredUnchanged(): void
    {
        $this->assertSame(self::sorted(self::VALID), $this->save(self::VALID));
    }

    /**
     * @return void
     */
    public function testNoParcelShopIdLeavesCartUntouched(): void
    {
        $this->assertSame([], $this->save(['gls_poland_parcel_shop_id' => null] + self::VALID));
    }

    /**
     * Formats a strict validator could wrongly reject (unknown GLS formats, data stored under 0.0.34).
     *
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function unusualButAcceptedProvider(): array
    {
        return [
            'id with dot, slash and space' => [['gls_poland_parcel_shop_id' => 'PL.12/3 A']],
            'id longer than 30' => [['gls_poland_parcel_shop_id' => str_repeat('A', 40)]],
            'id with surrounding spaces' => [['gls_poland_parcel_shop_id' => ' PL123 ']],
            'empty id' => [['gls_poland_parcel_shop_id' => '']],
            'three-letter country' => [['gls_poland_parcel_shop_country' => 'POL']],
            'lowercase country' => [['gls_poland_parcel_shop_country' => 'pl']],
            'zipcode with other characters' => [['gls_poland_parcel_shop_zipcode' => 'SW1A/1AA+']],
            'non-latin text' => [['gls_poland_parcel_shop_city' => 'Kraków – Śródmieście']],
            'markup (escaped on output)' => [['gls_poland_parcel_shop_name1' => '<b>Shop</b> & Co']],
        ];
    }

    /**
     * @dataProvider unusualButAcceptedProvider
     * @param array<string, mixed> $override
     * @return void
     */
    public function testUnusualValuesAreNeverRejectedAndStoredUnchanged(array $override): void
    {
        $values = $override + self::VALID;

        $this->assertSame(self::sorted($values), $this->save($values));
    }

    /**
     * @return void
     */
    public function testIdIsNeverModified(): void
    {
        $id = " PL\t1\x00 " . str_repeat('9', 40);

        $saved = $this->save(['gls_poland_parcel_shop_id' => $id] + self::VALID);

        $this->assertSame($id, $saved['gls_poland_parcel_shop_id']);
    }

    /**
     * @return void
     */
    public function testDisplayFieldsAreMadeSafeWithoutRejecting(): void
    {
        $saved = $this->save(
            [
                'gls_poland_parcel_shop_name1' => "Shop\r\nInjected\x00",
                'gls_poland_parcel_shop_city' => str_repeat('ż', 100),
                'gls_poland_parcel_shop_street' => "Bad \xC3\x28 UTF-8",
                'gls_poland_parcel_shop_country' => str_repeat('X', 11),
            ] + self::VALID
        );

        $this->assertSame('Shop  Injected ', $saved['gls_poland_parcel_shop_name1']);
        $this->assertSame(str_repeat('ż', 35), $saved['gls_poland_parcel_shop_city']);
        $this->assertTrue(mb_check_encoding($saved['gls_poland_parcel_shop_street'], 'UTF-8'));
        $this->assertStringStartsWith('Bad ', $saved['gls_poland_parcel_shop_street']);
        $this->assertSame(str_repeat('X', 10), $saved['gls_poland_parcel_shop_country']);
    }
}
