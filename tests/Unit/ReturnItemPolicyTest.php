<?php

declare(strict_types=1);

use App\Security\ReturnItemPolicy;
use PHPUnit\Framework\TestCase;

final class ReturnItemPolicyTest extends TestCase
{
    public function testRecalculatesSaleReturnAmountsFromOriginalInvoiceLines(): void
    {
        $result = ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 12,
                'product_id' => 4,
                'unit_id' => 2,
                'quantity' => 1,
                'unit_price' => 0.01,
                'subtotal' => 0.01,
            ]],
            [[
                'id' => 12,
                'product_id' => 4,
                'unit_id' => 2,
                'quantity' => 2,
                'net_total' => 180,
            ]],
            [],
            14
        );

        self::assertSame(90.0, $result['items'][0]['unit_price']);
        self::assertSame(90.0, $result['subtotal']);
        self::assertSame(12.6, $result['tax']);
        self::assertSame(102.6, $result['subtotal'] + $result['tax']);
    }

    public function testRecalculatesSaleReturnWithoutTax(): void
    {
        $result = ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 12,
                'product_id' => 4,
                'unit_id' => 2,
                'quantity' => 1,
            ]],
            [[
                'id' => 12,
                'product_id' => 4,
                'unit_id' => 2,
                'quantity' => 2,
                'net_total' => 180,
                'tax_amount' => 0,
            ]],
            [],
            0
        );

        self::assertSame(90.0, $result['items'][0]['unit_price']);
        self::assertSame(90.0, $result['subtotal']);
        self::assertSame(0.0, $result['tax']);
        self::assertSame(90.0, $result['subtotal'] + $result['tax']);
    }

    public function testRecalculatesTaxInclusiveSaleReturnFromOriginalGrossLineAmount(): void
    {
        $result = ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 13,
                'product_id' => 5,
                'unit_id' => 1,
                'quantity' => 1,
            ]],
            [[
                'id' => 13,
                'product_id' => 5,
                'unit_id' => 1,
                'quantity' => 2,
                'net_total' => 228,
                'tax_amount' => 28,
            ]],
            [],
            14,
            true
        );

        self::assertSame(100.0, $result['items'][0]['unit_price']);
        self::assertSame(100.0, $result['subtotal']);
        self::assertSame(14.0, $result['tax']);
        self::assertSame(114.0, $result['subtotal'] + $result['tax']);
    }

    public function testUsesSelectedOriginalLinePriceWhenDuplicateProductsHaveDifferentPrices(): void
    {
        $result = ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 13,
                'product_id' => 5,
                'unit_id' => 1,
                'quantity' => 1,
            ]],
            [
                [
                    'id' => 13,
                    'product_id' => 5,
                    'unit_id' => 1,
                    'quantity' => 1,
                    'net_total' => 114,
                    'tax_amount' => 14,
                ],
                [
                    'id' => 14,
                    'product_id' => 5,
                    'unit_id' => 1,
                    'quantity' => 1,
                    'net_total' => 228,
                    'tax_amount' => 28,
                ],
            ],
            [],
            14,
            true
        );

        self::assertSame(100.0, $result['items'][0]['unit_price']);
        self::assertSame(100.0, $result['subtotal']);
        self::assertSame(14.0, $result['tax']);
        self::assertSame(114.0, $result['subtotal'] + $result['tax']);
    }

    public function testRejectsReturningMoreThanTheRemainingQuantityOfSelectedDuplicateLine(): void
    {
        $this->expectException(DomainException::class);
        ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 13,
                'product_id' => 5,
                'unit_id' => 1,
                'quantity' => 1,
            ]],
            [
                [
                    'id' => 13,
                    'product_id' => 5,
                    'unit_id' => 1,
                    'quantity' => 1,
                    'net_total' => 114,
                    'tax_amount' => 14,
                ],
                [
                    'id' => 14,
                    'product_id' => 5,
                    'unit_id' => 1,
                    'quantity' => 2,
                    'net_total' => 228,
                    'tax_amount' => 28,
                ],
            ],
            [ReturnItemPolicy::groupKey(5, 1) => 1]
        );
    }

    public function testRecalculatesPurchaseReturnAmountsIncludingOriginalTax(): void
    {
        $result = ReturnItemPolicy::normalize(
            'purchase',
            [[
                'purchase_item_id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 1,
                'unit_price' => 9999,
                'subtotal' => 9999,
            ]],
            [[
                'id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 4,
                'subtotal' => 460,
                'tax_amount' => 60,
            ]],
            []
        );

        self::assertSame(100.0, $result['items'][0]['unit_price']);
        self::assertSame(100.0, $result['subtotal']);
        self::assertSame(15.0, $result['tax']);
    }

    public function testExpandsPurchaseReturnIntoOneItemPerSelectedSerial(): void
    {
        $result = ReturnItemPolicy::normalize(
            'purchase',
            [[
                'purchase_item_id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 2,
                'serials' => ['SN-001', 'SN-002'],
            ]],
            [[
                'id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 3,
                'subtotal' => 300,
                'has_serial_number' => 1,
                'serial_numbers' => ['SN-001', 'SN-002', 'SN-003'],
            ]],
            []
        );

        self::assertCount(2, $result['items']);
        self::assertSame(['SN-001', 'SN-002'], array_column($result['items'], 'serial'));
        self::assertSame([1.0, 1.0], array_column($result['items'], 'quantity'));
        self::assertSame(200.0, $result['subtotal']);
    }

    public function testRejectsPreviouslyReturnedSerialEvenWhenQuantityRemains(): void
    {
        $this->expectException(DomainException::class);
        ReturnItemPolicy::normalize(
            'purchase',
            [[
                'purchase_item_id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 1,
                'serials' => ['SN-001'],
            ]],
            [[
                'id' => 20,
                'product_id' => 8,
                'unit_id' => 1,
                'quantity' => 2,
                'subtotal' => 200,
                'has_serial_number' => 1,
                'serial_numbers' => ['SN-001', 'SN-002'],
            ]],
            [],
            0.0,
            false,
            ['8:SN-001']
        );
    }

    public function testRejectsQuantityBeyondPreviouslyReturnedBalancePerUnit(): void
    {
        $this->expectException(DomainException::class);
        ReturnItemPolicy::normalize(
            'sale',
            [['product_id' => 4, 'unit_id' => 1, 'quantity' => 2]],
            [[
                'id' => 12,
                'product_id' => 4,
                'unit_id' => 1,
                'quantity' => 3,
                'net_total' => 300,
            ]],
            [ReturnItemPolicy::groupKey(4, 1) => 2]
        );
    }

    public function testRejectsSourceItemFromAnotherInvoiceProductOrUnit(): void
    {
        $this->expectException(DomainException::class);
        ReturnItemPolicy::normalize(
            'sale',
            [[
                'sale_item_id' => 99,
                'product_id' => 4,
                'unit_id' => 1,
                'quantity' => 1,
            ]],
            [[
                'id' => 12,
                'product_id' => 4,
                'unit_id' => 1,
                'quantity' => 1,
                'net_total' => 100,
            ]],
            []
        );
    }
}
