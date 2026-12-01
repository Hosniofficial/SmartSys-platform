<?php

declare(strict_types=1);

use App\Handlers\SalesHandler;
use PHPUnit\Framework\TestCase;

final class SalesHandlerDisplayStatusTest extends TestCase
{
    public function testWorkflowStatusesArePreservedForDisplay(): void
    {
        $handler = (new ReflectionClass(SalesHandler::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(SalesHandler::class, 'resolveDynamicSaleStatus');
        $method->setAccessible(true);

        foreach (['rejected', 'pending_approval', 'awaiting_approval', 'draft', 'pending'] as $status) {
            self::assertSame(
                $status,
                $method->invoke($handler, $status, 175.0, 0.0, 0.0, 0.0, null, null, false, 0.0)
            );
        }
    }

    public function testNonPayableWorkflowStatusesHaveNoOutstandingBalance(): void
    {
        $handler = (new ReflectionClass(SalesHandler::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(SalesHandler::class, 'isNonPayableSaleStatus');
        $method->setAccessible(true);

        foreach (['rejected', 'pending_approval', 'awaiting_approval', 'draft', 'pending', 'canceled'] as $status) {
            self::assertTrue($method->invoke($handler, $status));
        }
        foreach (['pending_payment', 'partial', 'due', 'paid'] as $status) {
            self::assertFalse($method->invoke($handler, $status));
        }
    }
}
