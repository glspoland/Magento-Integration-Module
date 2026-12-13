<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Test\Unit\Plugin;

use GlsPoland\Shipping\Plugin\CartRepositoryPlugin;
use Magento\Framework\Exception\InputException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartExtensionFactory;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class CartRepositoryPluginTest extends TestCase
{
    private const VALID = [
        'gls_poland_parcel_shop_id' => 'PL12345',
        'gls_poland_parcel_shop_name1' => 'Kiosk Ruch',
        'gls_poland_parcel_shop_name2' => null,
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

        return $this->savedData;
    }

    /**
     * @return void
     */
    public function testValidValuesPassThrough(): void
    {
        $saved = $this->save(self::VALID);
        $expected = self::VALID;
        ksort($saved);
        ksort($expected);

        $this->assertSame($expected, $saved);
    }

    /**
     * @return void
     */
    public function testNoParcelShopIdLeavesCartUntouched(): void
    {
        $this->assertSame([], $this->save(['gls_poland_parcel_shop_id' => null] + self::VALID));
    }

    /**
     * @return void
     */
    public function testEmptyIdClearsSelection(): void
    {
        $saved = $this->save(['gls_poland_parcel_shop_id' => '  '] + self::VALID);

        $this->assertSame(array_fill_keys(array_keys(self::VALID), null), $saved);
    }

    /**
     * @return void
     */
    public function testTextFieldsAreNormalised(): void
    {
        $saved = $this->save(
            [
                'gls_poland_parcel_shop_name1' => "  <b>Shop</b>\r\nInjected  ",
                'gls_poland_parcel_shop_city' => str_repeat('ż', 100),
                'gls_poland_parcel_shop_street' => '   ',
                'gls_poland_parcel_shop_country' => 'pl',
            ] + self::VALID
        );

        // Output is HTML-escaped by the templates; here we only strip control chars and enforce lengths.
        $this->assertSame('<b>Shop</b> Injected', $saved['gls_poland_parcel_shop_name1']);
        $this->assertSame(str_repeat('ż', 35), $saved['gls_poland_parcel_shop_city']);
        $this->assertNull($saved['gls_poland_parcel_shop_street']);
        $this->assertSame('PL', $saved['gls_poland_parcel_shop_country']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function invalidProvider(): array
    {
        return [
            'id too long' => [['gls_poland_parcel_shop_id' => str_repeat('A', 31)]],
            'id with markup' => [['gls_poland_parcel_shop_id' => '<script>']],
            'id with spaces' => [['gls_poland_parcel_shop_id' => 'PL 123']],
            'id not scalar' => [['gls_poland_parcel_shop_id' => ['PL1']]],
            'country too long' => [['gls_poland_parcel_shop_country' => 'POL']],
            'country digits' => [['gls_poland_parcel_shop_country' => '12']],
            'zipcode too long' => [['gls_poland_parcel_shop_zipcode' => str_repeat('1', 21)]],
            'zipcode markup' => [['gls_poland_parcel_shop_zipcode' => '<img>']],
            'invalid utf-8' => [['gls_poland_parcel_shop_name1' => "\xC3\x28"]],
        ];
    }

    /**
     * @dataProvider invalidProvider
     * @param array<string, mixed> $override
     * @return void
     */
    public function testInvalidValuesAreRejected(array $override): void
    {
        $this->expectException(InputException::class);

        $this->save($override + self::VALID);
    }
}
