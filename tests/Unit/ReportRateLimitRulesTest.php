<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Heavy report endpoints must be covered by a per-endpoint rate limit rule. */
final class ReportRateLimitRulesTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_ENV['RATE_LIMIT_REPORTS_MAX'], $_ENV['RATE_LIMIT_REPORTS_WINDOW']);
    }

    /** @return array<int,array<string,mixed>> */
    private function rules(): array
    {
        $config = require dirname(__DIR__, 2) . '/config/security.php';

        return $config['rate_limiting']['rules'];
    }

    private function ruleFor(string $path): ?array
    {
        foreach ($this->rules() as $rule) {
            if (strpos($path, (string) $rule['path']) !== false) {
                return $rule;
            }
        }

        return null;
    }

    public function testReportAndAnalyticsEndpointsAreRateLimitedByDefault(): void
    {
        foreach ([
            '/api/v1/reports/sales/daily-summary',
            '/api/v1/reports/profit-loss',
            '/api/v1/reports/accounting/trial-balance',
            '/api/v1/analytics/sales',
        ] as $path) {
            $rule = $this->ruleFor($path);
            self::assertNotNull($rule, $path);
            self::assertSame(30, $rule['max_attempts'], $path);
            self::assertSame(60, $rule['window'], $path);
        }
    }

    public function testOrdinaryEndpointsAreNotAffected(): void
    {
        foreach (['/api/v1/sales', '/api/v1/products', '/api/v1/customers'] as $path) {
            self::assertNull($this->ruleFor($path), $path);
        }
    }

    public function testLimitsAreTunableFromTheEnvironment(): void
    {
        $_ENV['RATE_LIMIT_REPORTS_MAX'] = '7';
        $_ENV['RATE_LIMIT_REPORTS_WINDOW'] = '120';

        $rule = $this->ruleFor('/api/v1/reports/profit-loss');

        self::assertSame(7, $rule['max_attempts']);
        self::assertSame(120, $rule['window']);
    }
}
