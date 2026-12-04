<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Utils\ApiResponseEnvelope;
use App\Utils\SuperAdminHelper;
use PDO;
use PDOException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

/**
 * Restricts branch-scoped requests to the branches assigned to the user.
 */
final class BranchScopeMiddleware implements MiddlewareInterface
{
    private const BRANCH_SCOPED_PATHS = [
        '/api/v1/branches',
        '/api/v1/bootstrap',
        '/api/v1/inventory',
        '/api/v1/products',
        '/api/v1/sales',
        '/api/v1/returns',
        '/api/v1/purchases',
        '/api/v1/payments',
        '/api/v1/reports',
        '/api/v1/analytics',
        '/api/v1/sessions',
        '/api/v1/terminals',
        '/api/v1/cash-vouchers',
        '/api/v1/customers',
        '/api/v1/suppliers',
        '/api/v1/opening-balance',
        '/api/v1/product-branch',
        '/api/v1/repairs',
    ];

    private const BRANCH_WRITE_PATHS = [
        '/api/v1/customers',
        '/api/v1/inventory',
        '/api/v1/opening-balance',
        '/api/v1/payments',
        '/api/v1/product-branch',
        '/api/v1/purchases',
        '/api/v1/repairs',
        '/api/v1/returns',
        '/api/v1/sales',
        '/api/v1/sessions',
        '/api/v1/suppliers',
        '/api/v1/terminals',
        '/api/v1/cash-vouchers',
    ];

    public function __construct(private PDO $db)
    {
    }

    public function process(Request $request, RequestHandler $handler): Response
    {
        $path = $request->getUri()->getPath();
        $query = $request->getQueryParams();
        if (
            (!isset($query['branch_id']) || $query['branch_id'] === '')
            && isset($query['branchId'])
            && $query['branchId'] !== ''
        ) {
            $query['branch_id'] = $query['branchId'];
            $request = $request->withQueryParams($query);
        }
        $body = $request->getParsedBody();
        $requestedBranchIds = $this->collectBranchIds($query);

        if (is_array($body)) {
            $requestedBranchIds = array_merge($requestedBranchIds, $this->collectBranchIds($body));
            if ($this->isPathUnder($path, ['/api/v1/products'])) {
                $requestedBranchIds = array_merge(
                    $requestedBranchIds,
                    $this->collectProductBranchIds($body)
                );
            }
        }

        $headerBranchId = $request->getHeaderLine('X-Branch-Id');
        if ($headerBranchId !== '') {
            $requestedBranchIds[] = $headerBranchId;
        }

        $pathBranchId = $this->branchIdFromPath($path);
        if ($pathBranchId !== null) {
            $requestedBranchIds[] = $pathBranchId;
        }

        $isBranchScopedPath = $this->isBranchScopedPath($path);
        $resource = $this->branchScopedResourceFromPath($path);
        if (!$isBranchScopedPath && $requestedBranchIds === [] && $resource === null) {
            return $handler->handle($request);
        }

        $user = $request->getAttribute('user');
        $user = is_array($user) ? $user : null;
        if (SuperAdminHelper::isAdminOrAbove($user)) {
            return $handler->handle($request);
        }

        $userId = (int) ($user['id'] ?? 0);
        $tenantId = (int) $request->getAttribute('tenant_id');
        if ($userId <= 0 || $tenantId <= 0) {
            return $this->errorResponse('تعذر التحقق من نطاق الفروع للحساب.', 401);
        }

        try {
            $assignedBranchIds = $this->getAssignedBranchIds($userId, $tenantId);
            if ($resource !== null) {
                $resourceBranchId = $this->getResourceBranchId($resource, $tenantId);
                if ($resourceBranchId !== null) {
                    $requestedBranchIds[] = $resourceBranchId;
                }
            }
        } catch (PDOException $e) {
            error_log('Branch scope lookup failed: ' . $e->getMessage());
            return $this->errorResponse('تعذر التحقق من الفروع المعيّنة للحساب.', 500);
        }

        if ($assignedBranchIds === []) {
            return $this->errorResponse('لا يوجد فرع معيّن لهذا الحساب.', 403);
        }

        foreach ($requestedBranchIds as $requestedBranchId) {
            if (!is_scalar($requestedBranchId) || !ctype_digit((string) $requestedBranchId) || (int) $requestedBranchId <= 0) {
                return $this->errorResponse('معرّف الفرع غير صالح.', 400);
            }

            if (!in_array((int) $requestedBranchId, $assignedBranchIds, true)) {
                return $this->errorResponse('لا يمكنك الوصول إلى فرع غير معيّن لحسابك.', 403);
            }
        }

        $branchContext = $requestedBranchIds !== []
            ? (int) $requestedBranchIds[0]
            : (count($assignedBranchIds) === 1 ? $assignedBranchIds[0] : null);
        if (
            $branchContext === null
            && $request->getMethod() === 'POST'
            && $this->isPathUnder($path, self::BRANCH_WRITE_PATHS)
        ) {
            return $this->errorResponse('يرجى تحديد أحد الفروع المعيّنة لحسابك.', 400);
        }

        if ($branchContext !== null) {
            $user['branch_id'] = $branchContext;
            $request = $request->withAttribute('user', $user);

            if ($request->getMethod() === 'POST' && $this->isPathUnder($path, self::BRANCH_WRITE_PATHS)) {
                $body = $request->getParsedBody();
                if (is_array($body)) {
                    $bodyBranchId = $body['branch_id'] ?? $body['branchId'] ?? null;
                    if ($bodyBranchId === null || $bodyBranchId === '') {
                        $body['branch_id'] = $branchContext;
                        $request = $request->withParsedBody($body);
                    }
                }
            }
        }

        if ($isBranchScopedPath) {
            if ($requestedBranchIds === [] && $request->getMethod() === 'GET') {
                $canListAssignedBranches = $path === '/api/v1/branches'
                    || strpos($path, '/api/v1/bootstrap/') === 0;
                if (count($assignedBranchIds) !== 1 && !$canListAssignedBranches) {
                    return $this->errorResponse('يرجى تحديد أحد الفروع المعيّنة لحسابك.', 400);
                }

                if (count($assignedBranchIds) === 1) {
                    $query['branch_id'] = $assignedBranchIds[0];
                    $request = $request->withQueryParams($query);
                }
            }

            $request = $request->withAttribute('branch_scope_ids', $assignedBranchIds);
        }

        return $handler->handle($request);
    }

    /**
     * @return int[]
     */
    private function getAssignedBranchIds(int $userId, int $tenantId): array
    {
        $stmt = $this->db->prepare(
            'SELECT u.branch_id
             FROM users u
             JOIN branches b ON b.id = u.branch_id AND b.tenant_id = u.tenant_id
             WHERE u.id = ? AND u.tenant_id = ? AND u.branch_id > 0
             LIMIT 1'
        );
        $stmt->execute([$userId, $tenantId]);
        $branchId = $stmt->fetchColumn();

        if ($branchId !== false && $branchId !== null && (int) $branchId > 0) {
            return [(int) $branchId];
        }

        $stmt = $this->db->prepare(
            'SELECT DISTINCT branch_user_permissions.branch_id
             FROM branch_user_permissions
             JOIN branches ON branches.id = branch_user_permissions.branch_id
                           AND branches.tenant_id = branch_user_permissions.tenant_id
             WHERE branch_user_permissions.tenant_id = ?
               AND branch_user_permissions.user_id = ?
               AND branch_user_permissions.branch_id > 0
             ORDER BY branch_user_permissions.branch_id'
        );
        $stmt->execute([$tenantId, $userId]);

        return array_values(array_unique(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
    }

    /**
     * @param array<string|int, mixed> $values
     * @return array<int, mixed>
     */
    private function collectBranchIds(array $values): array
    {
        $branchIds = [];
        foreach ($values as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if ($normalizedKey === 'branch_id' || $normalizedKey === 'branchid') {
                if ($value !== null && $value !== '') {
                    $branchIds[] = $value;
                }
                continue;
            }

        }

        return $branchIds;
    }

    /**
     * @param array<string|int, mixed> $body
     * @return array<int, mixed>
     */
    private function collectProductBranchIds(array $body): array
    {
        $assignments = $body['branch_assignments'] ?? $body['branchAssignments'] ?? null;
        if (!is_array($assignments)) {
            return [];
        }

        $branchIds = $assignments['branch_ids'] ?? $assignments['branchIds'] ?? [];
        return is_array($branchIds) ? array_values($branchIds) : [$branchIds];
    }

    private function branchIdFromPath(string $path): ?int
    {
        if (preg_match('#^/api/v1/branches/([1-9][0-9]*)(?:/|$)#', $path, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }

    /**
     * @return array{table: string, id: int}|null
     */
    private function branchScopedResourceFromPath(string $path): ?array
    {
        $resources = [
            '#^/api/v1/returns/(?:sale|purchase)/([1-9][0-9]*)(?:/|$)#' => 'returns',
            '#^/api/v1/(sales|purchases|returns|sessions|cash-vouchers|customers|suppliers|repairs)/([1-9][0-9]*)(?:/|$)#' => null,
        ];

        foreach ($resources as $pattern => $table) {
            if (preg_match($pattern, $path, $matches) !== 1) {
                continue;
            }

            if ($table === null) {
                $table = match ($matches[1]) {
                    'sales' => 'sales',
                    'purchases' => 'purchases',
                    'returns' => 'returns',
                    'sessions' => 'cashier_sessions',
                    'cash-vouchers' => 'cash_vouchers',
                    'customers' => 'customers',
                    'suppliers' => 'suppliers',
                    'repairs' => 'repair_orders',
                };
                $id = (int) $matches[2];
            } else {
                $id = (int) $matches[1];
            }

            return ['table' => $table, 'id' => $id];
        }

        return null;
    }

    /**
     * @param array{table: string, id: int} $resource
     */
    private function getResourceBranchId(array $resource, int $tenantId): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT branch_id FROM {$resource['table']} WHERE id = ? AND tenant_id = ? LIMIT 1"
        );
        $stmt->execute([$resource['id'], $tenantId]);
        $branchId = $stmt->fetchColumn();

        return $branchId !== false && $branchId !== null && (int) $branchId > 0
            ? (int) $branchId
            : null;
    }

    private function isBranchScopedPath(string $path): bool
    {
        return $this->isPathUnder($path, self::BRANCH_SCOPED_PATHS);
    }

    /**
     * @param string[] $prefixes
     */
    private function isPathUnder(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if ($path === $prefix || strpos($path, $prefix . '/') === 0) {
                return true;
            }
        }

        return false;
    }

    private function errorResponse(string $message, int $status): Response
    {
        $response = new SlimResponse();
        $response->getBody()->write(json_encode(
            ApiResponseEnvelope::normalize([
                'status' => 'error',
                'message' => $message,
            ], $status),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStatus($status);
    }
}
