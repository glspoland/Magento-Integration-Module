<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Plugin;

use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartExtensionFactory;
use Magento\Quote\Api\Data\CartInterface;

class CartRepositoryPlugin
{
    /**
     * Display-only parcel shop fields and their column lengths (etc/db_schema.xml, quote and sales_order).
     * The parcel shop ID is not listed: it is sent to GLS as-is and must never be altered.
     */
    private const DISPLAY_FIELD_MAX_LENGTHS = [
        'gls_poland_parcel_shop_name1' => 50,
        'gls_poland_parcel_shop_name2' => 50,
        'gls_poland_parcel_shop_name3' => 50,
        'gls_poland_parcel_shop_country' => 10,
        'gls_poland_parcel_shop_zipcode' => 20,
        'gls_poland_parcel_shop_city' => 35,
        'gls_poland_parcel_shop_street' => 60,
    ];

    /** @var CartExtensionFactory */
    protected CartExtensionFactory $extensionFactory;

    /**
     * Class constructor
     *
     * @param CartExtensionFactory $extensionFactory
     */
    public function __construct(CartExtensionFactory $extensionFactory)
    {
        $this->extensionFactory = $extensionFactory;
    }

    /**
     * After get cart
     *
     * @param CartRepositoryInterface $subject
     * @param CartInterface $resultCart
     * @return CartInterface
     */
    public function afterGet(CartRepositoryInterface $subject, CartInterface $resultCart): CartInterface
    {
        $this->loadExtensionAttributes($resultCart);

        return $resultCart;
    }

    /**
     * After get cart for customer
     *
     * @param CartRepositoryInterface $subject
     * @param CartInterface $resultCart
     * @return CartInterface
     */
    public function afterGetForCustomer(CartRepositoryInterface $subject, CartInterface $resultCart): CartInterface
    {
        $this->loadExtensionAttributes($resultCart);

        return $resultCart;
    }

    /**
     * After get active cart
     *
     * @param CartRepositoryInterface $subject
     * @param CartInterface $resultCart
     * @return CartInterface
     */
    public function afterGetActive(CartRepositoryInterface $subject, CartInterface $resultCart): CartInterface
    {
        $this->loadExtensionAttributes($resultCart);

        return $resultCart;
    }

    /**
     * After get active cart for customer
     *
     * @param CartRepositoryInterface $subject
     * @param CartInterface $resultCart
     * @return CartInterface
     */
    public function afterGetActiveForCustomer(
        CartRepositoryInterface $subject,
        CartInterface $resultCart
    ): CartInterface {
        $this->loadExtensionAttributes($resultCart);

        return $resultCart;
    }

    /**
     * Before save cart
     *
     * @param CartRepositoryInterface $subject
     * @param CartInterface $cart
     * @return CartInterface[]
     */
    public function beforeSave(CartRepositoryInterface $subject, CartInterface $cart): array
    {
        $extensionAttributes = $cart->getExtensionAttributes() ?: $this->extensionFactory->create();

        if ($extensionAttributes !== null && $extensionAttributes->getGlsPolandParcelShopId() !== null) {
            // The ID is stored exactly as received: it is what GLS uses for delivery.
            $cart->setData('gls_poland_parcel_shop_id', $extensionAttributes->getGlsPolandParcelShopId());

            $displayFields = [
                'gls_poland_parcel_shop_name1' => $extensionAttributes->getGlsPolandParcelShopName1(),
                'gls_poland_parcel_shop_name2' => $extensionAttributes->getGlsPolandParcelShopName2(),
                'gls_poland_parcel_shop_name3' => $extensionAttributes->getGlsPolandParcelShopName3(),
                'gls_poland_parcel_shop_country' => $extensionAttributes->getGlsPolandParcelShopCountry(),
                'gls_poland_parcel_shop_zipcode' => $extensionAttributes->getGlsPolandParcelShopZipcode(),
                'gls_poland_parcel_shop_city' => $extensionAttributes->getGlsPolandParcelShopCity(),
                'gls_poland_parcel_shop_street' => $extensionAttributes->getGlsPolandParcelShopStreet(),
            ];

            foreach ($displayFields as $column => $value) {
                $cart->setData(
                    $column,
                    $this->sanitiseDisplayValue($value, self::DISPLAY_FIELD_MAX_LENGTHS[$column])
                );
            }
        }

        return [$cart];
    }

    /**
     * Make a display-only value safe to store; never rejects data.
     *
     * These fields come from GLS (checkout) but are also writable by customers through
     * PUT /V1/carts/mine. No format is enforced, since GLS data formats are not documented here:
     * invalid UTF-8 is scrubbed, control characters become spaces, and the value is cut to its
     * column length (which the database would otherwise reject or truncate). Values that already
     * fit are returned unchanged; non-string values are passed through as before.
     *
     * @param mixed $value
     * @param int $maxLength
     * @return mixed
     */
    private function sanitiseDisplayValue(mixed $value, int $maxLength): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        $value = mb_scrub($value, 'UTF-8');
        $value = (string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);

        return mb_strlen($value, 'UTF-8') > $maxLength ? mb_substr($value, 0, $maxLength, 'UTF-8') : $value;
    }

    /**
     * Load extension attributes
     *
     * @param CartInterface $cart
     * @return void
     */
    private function loadExtensionAttributes(CartInterface $cart): void
    {
        $extensionAttributes = $cart->getExtensionAttributes() ?: $this->extensionFactory->create();
        $glsPolandParcelShopId = $cart->getData('gls_poland_parcel_shop_id');
        $glsPolandParcelShopName1 = $cart->getData('gls_poland_parcel_shop_name1');
        $glsPolandParcelShopName2 = $cart->getData('gls_poland_parcel_shop_name2');
        $glsPolandParcelShopName3 = $cart->getData('gls_poland_parcel_shop_name3');
        $glsPolandParcelShopCountry = $cart->getData('gls_poland_parcel_shop_country');
        $glsPolandParcelShopZipcode = $cart->getData('gls_poland_parcel_shop_zipcode');
        $glsPolandParcelShopCity = $cart->getData('gls_poland_parcel_shop_city');
        $glsPolandParcelShopStreet = $cart->getData('gls_poland_parcel_shop_street');
        $extensionAttributes->setGlsPolandParcelShopId($glsPolandParcelShopId);
        $extensionAttributes->setGlsPolandParcelShopName1($glsPolandParcelShopName1);
        $extensionAttributes->setGlsPolandParcelShopName2($glsPolandParcelShopName2);
        $extensionAttributes->setGlsPolandParcelShopName3($glsPolandParcelShopName3);
        $extensionAttributes->setGlsPolandParcelShopCountry($glsPolandParcelShopCountry);
        $extensionAttributes->setGlsPolandParcelShopZipcode($glsPolandParcelShopZipcode);
        $extensionAttributes->setGlsPolandParcelShopCity($glsPolandParcelShopCity);
        $extensionAttributes->setGlsPolandParcelShopStreet($glsPolandParcelShopStreet);
        $cart->setExtensionAttributes($extensionAttributes);
    }
}
