<?php

declare(strict_types=1);

namespace GlsPoland\Shipping\Plugin;

use Magento\Framework\Exception\InputException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartExtensionFactory;
use Magento\Quote\Api\Data\CartInterface;

class CartRepositoryPlugin
{
    /** Lengths follow the quote/sales_order columns in etc/db_schema.xml. */
    private const TEXT_FIELD_MAX_LENGTHS = [
        'gls_poland_parcel_shop_name1' => 50,
        'gls_poland_parcel_shop_name2' => 50,
        'gls_poland_parcel_shop_name3' => 50,
        'gls_poland_parcel_shop_city' => 35,
        'gls_poland_parcel_shop_street' => 60,
    ];

    /** Coded fields are rejected (not truncated) when malformed or longer than their column. */
    private const ID_PATTERN = '/^[A-Za-z0-9_-]{1,30}$/';
    private const COUNTRY_PATTERN = '/^[A-Za-z]{2}$/';
    private const ZIPCODE_PATTERN = '/^[A-Za-z0-9 -]{1,20}$/';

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
     * @throws InputException
     */
    public function beforeSave(CartRepositoryInterface $subject, CartInterface $cart): array
    {
        $extensionAttributes = $cart->getExtensionAttributes() ?: $this->extensionFactory->create();

        if ($extensionAttributes !== null && $extensionAttributes->getGlsPolandParcelShopId() !== null) {
            $parcelShopData = $this->validateParcelShopData(
                [
                    'gls_poland_parcel_shop_id' => $extensionAttributes->getGlsPolandParcelShopId(),
                    'gls_poland_parcel_shop_name1' => $extensionAttributes->getGlsPolandParcelShopName1(),
                    'gls_poland_parcel_shop_name2' => $extensionAttributes->getGlsPolandParcelShopName2(),
                    'gls_poland_parcel_shop_name3' => $extensionAttributes->getGlsPolandParcelShopName3(),
                    'gls_poland_parcel_shop_country' => $extensionAttributes->getGlsPolandParcelShopCountry(),
                    'gls_poland_parcel_shop_zipcode' => $extensionAttributes->getGlsPolandParcelShopZipcode(),
                    'gls_poland_parcel_shop_city' => $extensionAttributes->getGlsPolandParcelShopCity(),
                    'gls_poland_parcel_shop_street' => $extensionAttributes->getGlsPolandParcelShopStreet(),
                ]
            );

            foreach ($parcelShopData as $column => $value) {
                $cart->setData($column, $value);
            }
        }

        return [$cart];
    }

    /**
     * Validate and normalise parcel shop data before it is stored on the cart (and later the order).
     *
     * These values are writable by customers through PUT /V1/carts/mine, so they are checked by
     * format only (no GLS lookup): only the ID is sent to GLS, and must look like a GLS ID; display
     * fields are trimmed, stripped of control characters and cut to their column length. An empty ID
     * clears the selection.
     *
     * @param array $data
     * @return array
     * @throws InputException
     */
    private function validateParcelShopData(array $data): array
    {
        $parcelShopId = $this->normaliseText($data['gls_poland_parcel_shop_id']);

        if ($parcelShopId === null) {
            return array_fill_keys(array_keys($data), null);
        }

        if (!preg_match(self::ID_PATTERN, $parcelShopId)) {
            throw new InputException(__('Invalid GLS parcel shop ID.'));
        }

        $result = ['gls_poland_parcel_shop_id' => $parcelShopId];

        foreach (self::TEXT_FIELD_MAX_LENGTHS as $column => $maxLength) {
            $result[$column] = $this->normaliseText($data[$column] ?? null, $maxLength);
        }

        $country = $this->normaliseText($data['gls_poland_parcel_shop_country'] ?? null);

        if ($country !== null && !preg_match(self::COUNTRY_PATTERN, $country)) {
            throw new InputException(__('Invalid GLS parcel shop country.'));
        }

        $zipcode = $this->normaliseText($data['gls_poland_parcel_shop_zipcode'] ?? null);

        if ($zipcode !== null && !preg_match(self::ZIPCODE_PATTERN, $zipcode)) {
            throw new InputException(__('Invalid GLS parcel shop zipcode.'));
        }

        $result['gls_poland_parcel_shop_country'] = $country !== null ? strtoupper($country) : null;
        $result['gls_poland_parcel_shop_zipcode'] = $zipcode;

        return $result;
    }

    /**
     * Trim, replace control characters and optionally cut to a maximum length; empty becomes null.
     *
     * @param mixed $value
     * @param int|null $maxLength Null keeps the full value (caller validates the length)
     * @return string|null
     * @throws InputException
     */
    private function normaliseText(mixed $value, ?int $maxLength = null): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_scalar($value) || !mb_check_encoding((string)$value, 'UTF-8')) {
            throw new InputException(__('Invalid GLS parcel shop data.'));
        }

        $value = trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$value));
        if ($maxLength !== null) {
            $value = mb_substr($value, 0, $maxLength);
        }

        return $value !== '' ? $value : null;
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
