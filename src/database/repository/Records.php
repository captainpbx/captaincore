<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Database\Repository;

use CaptainPbx\CaptainCore\Database\Audit\AuditEvent;
use CaptainPbx\CaptainCore\Database\Audit\AuditHook;
use CaptainPbx\CaptainCore\Database\Audit\SecretRedactor;
use CaptainPbx\CaptainCore\Database\Clock;
use CaptainPbx\CaptainCore\Database\Connection;
use CaptainPbx\CaptainCore\Database\Exception\CrossTenantAccessException;
use CaptainPbx\CaptainCore\Database\Exception\DatabaseException;
use CaptainPbx\CaptainCore\Database\Exception\MissingTenantContextException;
use CaptainPbx\CaptainCore\Database\TableKind;
use CaptainPbx\CaptainCore\Database\Tenant\TenantContext;
use CaptainPbx\CaptainCore\Database\Ulid;

/**
 * Tenant-scoped persistence. Accidental cross-tenant access is a framework defect.
 */
final class Records
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TableDefinition $table,
        private readonly ?TenantContext $tenant,
        private readonly AuditHook $audit,
        private readonly Clock $clock,
    ) {
        if ($this->table->kind === TableKind::TENANT) {
            if ($this->tenant === null || !$this->tenant->isTenant()) {
                throw MissingTenantContextException::forTable($this->table->name);
            }
        } elseif ($this->tenant !== null && $this->tenant->isTenant()) {
            throw new DatabaseException(
                'SYSTEM/GLOBAL table "' . $this->table->name . '" cannot be opened with a customer TenantContext'
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        Ulid::assertValid($id);
        $sql = $this->selectSql() . ' WHERE ' . $this->idPredicate();
        $params = $this->scopedParams(['id' => $id]);
        $row = $this->connection->selectOne($sql, array_values($params));

        return $row === null ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $sql = $this->selectSql();
        $params = [];
        if ($this->isTenantTable()) {
            $sql .= ' WHERE ' . $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        if ($this->table->softDelete) {
            $sql .= $this->isTenantTable() ? ' AND ' : ' WHERE ';
            $sql .= $this->deletedPredicate();
        }
        $sql .= ' ORDER BY ' . $this->qi('id');

        return $this->connection->select($sql, $params);
    }

    /**
     * Equality filter. tenant_id may not be supplied by the caller.
     *
     * @param array<string, mixed> $equals
     * @return list<array<string, mixed>>
     */
    public function where(array $equals): array
    {
        if (array_key_exists('tenant_id', $equals)) {
            throw CrossTenantAccessException::query($this->table->name);
        }
        $clauses = [];
        $params = [];
        if ($this->isTenantTable()) {
            $clauses[] = $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        foreach ($equals as $column => $value) {
            $clauses[] = $this->qi($this->assertColumn($column)) . ' = ?';
            $params[] = $value;
        }
        if ($this->table->softDelete) {
            $clauses[] = $this->deletedPredicate();
        }
        $sql = $this->selectSql();
        if ($clauses !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }

        return $this->connection->select($sql, $params);
    }

    /**
     * Comparison filter. tenant_id may not be supplied. Operators: = != < > <= >= LIKE IN
     *
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @return list<array<string, mixed>>
     */
    public function filter(array $predicates, string $orderColumn = 'id', string $direction = 'ASC', ?int $limit = null, int $offset = 0): array
    {
        [$sql, $params] = $this->filterSql($predicates);
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $sql .= ' ORDER BY ' . $this->qi($this->assertColumn($orderColumn)) . ' ' . $direction;
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
            if ($offset > 0) {
                $sql .= ' OFFSET ' . max(0, $offset);
            }
        }

        return $this->connection->select($sql, $params);
    }

    /**
     * Tenant-scoped filtered page with optional OR LIKE search across columns.
     *
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @param list<string> $likeColumns
     * @return list<array<string, mixed>>
     */
    public function filterPage(
        array $predicates,
        string $orderColumn,
        string $direction,
        int $limit,
        int $offset,
        array $likeColumns = [],
        string $needle = '',
    ): array {
        [$where, $params] = $this->filterWhere($predicates, $likeColumns, $needle);
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $sql = $this->selectSql();
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }
        $sql .= ' ORDER BY ' . $this->qi($this->assertColumn($orderColumn)) . ' ' . $direction
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        return $this->connection->select($sql, $params);
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @param list<string> $likeColumns
     */
    public function filterPageCount(array $predicates, array $likeColumns = [], string $needle = ''): int
    {
        [$where, $params] = $this->filterWhere($predicates, $likeColumns, $needle);
        $sql = 'SELECT COUNT(*) AS c FROM ' . $this->qi($this->table->name);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }
        $row = $this->connection->selectOne($sql, $params);

        return (int) ($row['c'] ?? 0);
    }

    /**
     * Tenant-scoped page. $likeColumns + $needle become OR LIKE predicates (fail closed: tenant still required).
     *
     * @param list<string> $likeColumns
     * @return list<array<string, mixed>>
     */
    public function page(
        string $orderColumn,
        int $limit,
        int $offset,
        array $likeColumns = [],
        string $needle = '',
        bool $orderNumeric = false,
    ): array {
        [$where, $params] = $this->searchWhere($likeColumns, $needle);
        $order = $this->qi($this->assertColumn($orderColumn));
        if ($orderNumeric) {
            $order = $this->connection->driver() === 'mysql'
                ? 'CAST(' . $order . ' AS UNSIGNED)'
                : 'CAST(' . $order . ' AS INTEGER)';
        }
        $sql = $this->selectSql();
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }
        $sql .= ' ORDER BY ' . $order . ' ASC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);

        return $this->connection->select($sql, $params);
    }

    /**
     * @param list<string> $likeColumns
     */
    public function pageCount(array $likeColumns = [], string $needle = ''): int
    {
        [$where, $params] = $this->searchWhere($likeColumns, $needle);
        $sql = 'SELECT COUNT(*) AS c FROM ' . $this->qi($this->table->name);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }
        $row = $this->connection->selectOne($sql, $params);

        return (int) ($row['c'] ?? 0);
    }

    /**
     * One column, tenant-scoped. Used for next-number hints without hydrating rows.
     *
     * @return list<string>
     */
    public function pluck(string $column): array
    {
        $col = $this->qi($this->assertColumn($column));
        $sql = 'SELECT ' . $col . ' FROM ' . $this->qi($this->table->name);
        $params = [];
        $clauses = [];
        if ($this->isTenantTable()) {
            $clauses[] = $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        if ($this->table->softDelete) {
            $clauses[] = $this->deletedPredicate();
        }
        if ($clauses !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $clauses);
        }
        $out = [];
        foreach ($this->connection->select($sql, $params) as $row) {
            $out[] = (string) ($row[$column] ?? '');
        }

        return $out;
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     */
    public function count(array $predicates = []): int
    {
        [$whereSql, $params] = $this->filterWhere($predicates);
        $sql = 'SELECT COUNT(*) AS c FROM ' . $this->qi($this->table->name);
        if ($whereSql !== '') {
            $sql .= ' WHERE ' . $whereSql;
        }
        $row = $this->connection->selectOne($sql, $params);

        return (int) ($row['c'] ?? 0);
    }

    /**
     * Ids for bulk retention. Does not audit (one purge audit is recorded by RetentionPurger).
     *
     * @return list<string>
     */
    public function idsOlderThan(string $column, string $before, int $limit): array
    {
        $rows = $this->filter([[$this->assertColumn($column), '<', $before]], 'id', 'ASC', $limit);
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (string) $row['id'];
        }

        return $ids;
    }

    /**
     * Hard-delete by id. Tenant-scoped. No per-row audit (volume tables).
     *
     * @param list<string> $ids
     */
    public function purgeIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        foreach ($ids as $id) {
            Ulid::assertValid($id);
        }
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $sql = 'DELETE FROM ' . $this->qi($this->table->name) . ' WHERE ' . $this->qi('id') . ' IN (' . $placeholders . ')';
        $params = $ids;
        if ($this->isTenantTable()) {
            $sql .= ' AND ' . $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        $this->connection->execute($sql, $params);

        return count($ids);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): string
    {
        $this->rejectTenantOverride($data);
        $id = isset($data['id']) ? (string) $data['id'] : Ulid::generate();
        Ulid::assertValid($id);
        unset($data['id'], $data['created_at'], $data['updated_at'], $data['tenant_id']);
        $now = $this->now();
        $row = ['id' => $id] + $data;
        if ($this->isTenantTable()) {
            $row['tenant_id'] = $this->requireTenantId();
        }
        $row['created_at'] = $now;
        $row['updated_at'] = $now;
        if ($this->table->softDelete && !array_key_exists('deleted_at', $row)) {
            $row['deleted_at'] = null;
        }

        $columns = array_keys($row);
        $quoted = implode(', ', array_map(fn (string $c): string => $this->qi($this->assertColumn($c)), $columns));
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $this->connection->execute(
            'INSERT INTO ' . $this->qi($this->table->name) . ' (' . $quoted . ') VALUES (' . $placeholders . ')',
            array_values($row),
        );
        $this->audit->record(new AuditEvent(
            'insert',
            $this->table->name,
            $this->table->kind,
            $id,
            $this->tenant?->tenantIdOrNull(),
            null,
            SecretRedactor::row($row),
        ));

        return $id;
    }

    /**
     * One conditional update. True only when the row was still $from.
     */
    public function transition(string $id, string $from, string $to): bool
    {
        Ulid::assertValid($id);
        $statement = $this->connection->execute(
            'UPDATE ' . $this->qi($this->table->name)
            . ' SET ' . $this->qi('status') . ' = ?, ' . $this->qi('updated_at') . ' = ?'
            . ' WHERE ' . $this->idPredicate() . ' AND ' . $this->qi('status') . ' = ?',
            [$to, $this->now(), ...array_values($this->scopedParams(['id' => $id])), $from],
        );

        return $statement->rowCount() > 0;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(string $id, array $data): void
    {
        Ulid::assertValid($id);
        $before = $this->find($id);
        if ($before === null) {
            throw new DatabaseException('Row not found in ' . $this->table->name);
        }
        $this->rejectTenantOverride($data);
        unset($data['id'], $data['tenant_id'], $data['created_at']);
        $data['updated_at'] = $this->now();
        $sets = [];
        $params = [];
        foreach ($data as $column => $value) {
            $sets[] = $this->qi($this->assertColumn($column)) . ' = ?';
            $params[] = $value;
        }
        $params = [...$params, ...array_values($this->scopedParams(['id' => $id]))];
        $this->connection->execute(
            'UPDATE ' . $this->qi($this->table->name) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $this->idPredicate(),
            $params,
        );
        $after = $this->find($id);
        $this->audit->record(new AuditEvent(
            'update',
            $this->table->name,
            $this->table->kind,
            $id,
            $this->tenant?->tenantIdOrNull(),
            SecretRedactor::row($before),
            SecretRedactor::row($after),
        ));
    }

    public function delete(string $id): void
    {
        Ulid::assertValid($id);
        $before = $this->find($id);
        if ($before === null) {
            throw new DatabaseException('Row not found in ' . $this->table->name);
        }
        if ($this->table->softDelete) {
            $this->update($id, ['deleted_at' => $this->now()]);
            return;
        }
        $this->connection->execute(
            'DELETE FROM ' . $this->qi($this->table->name) . ' WHERE ' . $this->idPredicate(),
            array_values($this->scopedParams(['id' => $id])),
        );
        $this->audit->record(new AuditEvent(
            'delete',
            $this->table->name,
            $this->table->kind,
            $id,
            $this->tenant?->tenantIdOrNull(),
            SecretRedactor::row($before),
            null,
        ));
    }

    public function forceDelete(string $id): void
    {
        Ulid::assertValid($id);
        $lookup = 'SELECT * FROM ' . $this->qi($this->table->name) . ' WHERE ' . $this->qi('id') . ' = ?';
        $lookupParams = [$id];
        if ($this->isTenantTable()) {
            $lookup .= ' AND ' . $this->tenantPredicate();
            $lookupParams[] = $this->requireTenantId();
        }
        $before = $this->connection->selectOne($lookup, $lookupParams);
        $sql = 'DELETE FROM ' . $this->qi($this->table->name) . ' WHERE ' . $this->qi('id') . ' = ?';
        $params = [$id];
        if ($this->isTenantTable()) {
            $sql .= ' AND ' . $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        $this->connection->execute($sql, $params);
        if ($before !== null) {
            $this->audit->record(new AuditEvent(
                'delete',
                $this->table->name,
                $this->table->kind,
                $id,
                $this->tenant?->tenantIdOrNull(),
                SecretRedactor::row($before),
                null,
            ));
        }
    }

    private function selectSql(): string
    {
        return 'SELECT * FROM ' . $this->qi($this->table->name);
    }

    private function idPredicate(): string
    {
        $sql = $this->qi('id') . ' = ?';
        if ($this->isTenantTable()) {
            $sql .= ' AND ' . $this->tenantPredicate();
        }
        if ($this->table->softDelete) {
            $sql .= ' AND ' . $this->deletedPredicate();
        }

        return $sql;
    }

    private function tenantPredicate(): string
    {
        return $this->qi('tenant_id') . ' = ?';
    }

    private function deletedPredicate(): string
    {
        return $this->qi('deleted_at') . ' IS NULL';
    }

    /**
     * @param array{id: string} $ids
     * @return array<string, string>
     */
    private function scopedParams(array $ids): array
    {
        $params = ['id' => $ids['id']];
        if ($this->isTenantTable()) {
            $params['tenant_id'] = $this->requireTenantId();
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function rejectTenantOverride(array $data): void
    {
        if (!array_key_exists('tenant_id', $data)) {
            return;
        }
        if (!$this->isTenantTable()) {
            throw new DatabaseException('SYSTEM/GLOBAL table "' . $this->table->name . '" must not set tenant_id');
        }
        if ((string) $data['tenant_id'] !== $this->requireTenantId()) {
            throw CrossTenantAccessException::write($this->table->name);
        }
    }

    private function isTenantTable(): bool
    {
        return $this->table->kind === TableKind::TENANT;
    }

    private function requireTenantId(): string
    {
        if ($this->tenant === null || !$this->tenant->isTenant()) {
            throw MissingTenantContextException::forTable($this->table->name);
        }

        return $this->tenant->tenantId();
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s.u');
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @return array{0: string, 1: list<mixed>}
     */
    private function filterSql(array $predicates): array
    {
        [$where, $params] = $this->filterWhere($predicates);
        $sql = $this->selectSql();
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }

        return [$sql, $params];
    }

    /**
     * One predicate as SQL. ['', 'OR', [pred, pred, ...]] groups predicates with OR.
     *
     * @param array{0: string, 1: string, 2: mixed} $pred
     * @param list<mixed> $params
     */
    private function predicateSql(array $pred, array &$params): string
    {
        $column = (string) ($pred[0] ?? '');
        $op = (string) ($pred[1] ?? '');
        $value = $pred[2] ?? null;
        if ($column === 'tenant_id') {
            throw CrossTenantAccessException::query($this->table->name);
        }
        if ($op === 'OR') {
            if ($column !== '' || !is_array($value) || $value === []) {
                throw new DatabaseException('OR requires a non-empty list of predicates');
            }
            $parts = [];
            foreach ($value as $inner) {
                if (!is_array($inner) || ($inner[1] ?? '') === 'OR') {
                    throw new DatabaseException('Invalid OR predicate');
                }
                $parts[] = $this->predicateSql($inner, $params);
            }

            return '(' . implode(' OR ', $parts) . ')';
        }
        if (!in_array($op, ['=', '!=', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE', 'IN', 'NOT IN'], true)) {
            throw new DatabaseException('Invalid filter operator');
        }
        if ($op === 'IN' || $op === 'NOT IN') {
            if (!is_array($value) || $value === []) {
                throw new DatabaseException($op . ' requires a non-empty list');
            }
            foreach ($value as $item) {
                $params[] = $item;
            }

            return $this->qi($this->assertColumn($column)) . ' ' . $op . ' (' . implode(', ', array_fill(0, count($value), '?')) . ')';
        }
        $params[] = $value;

        return $this->qi($this->assertColumn($column)) . ' ' . $op . ' ?';
    }

    /**
     * Row counts per value of one column, for filter facets.
     *
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @return array<string, int>
     */
    public function countBy(string $column, array $predicates, array $likeColumns = [], string $needle = ''): array
    {
        [$where, $params] = $this->filterWhere($predicates, $likeColumns, $needle);
        $col = $this->qi($this->assertColumn($column));
        $sql = 'SELECT ' . $col . ' AS v, COUNT(*) AS c FROM ' . $this->qi($this->table->name);
        if ($where !== '') {
            $sql .= ' WHERE ' . $where;
        }
        $sql .= ' GROUP BY ' . $col;
        $out = [];
        foreach ($this->connection->select($sql, $params) as $row) {
            $out[(string) $row['v']] = (int) $row['c'];
        }

        return $out;
    }

    /**
     * @param list<array{0: string, 1: string, 2: mixed}> $predicates
     * @param list<string> $likeColumns
     * @return array{0: string, 1: list<mixed>}
     */
    private function filterWhere(array $predicates, array $likeColumns = [], string $needle = ''): array
    {
        $clauses = [];
        $params = [];
        if ($this->isTenantTable()) {
            $clauses[] = $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        foreach ($predicates as $pred) {
            $clauses[] = $this->predicateSql($pred, $params);
        }
        $needle = str_replace(['%', '_'], '', trim($needle));
        if ($needle !== '' && $likeColumns !== []) {
            $likes = [];
            $term = '%' . $needle . '%';
            foreach ($likeColumns as $column) {
                $likes[] = $this->qi($this->assertColumn($column)) . ' LIKE ?';
                $params[] = $term;
            }
            $clauses[] = '(' . implode(' OR ', $likes) . ')';
        }
        if ($this->table->softDelete) {
            $clauses[] = $this->deletedPredicate();
        }

        return [implode(' AND ', $clauses), $params];
    }

    /**
     * @param list<string> $likeColumns
     * @return array{0: string, 1: list<mixed>}
     */
    private function searchWhere(array $likeColumns, string $needle): array
    {
        $clauses = [];
        $params = [];
        if ($this->isTenantTable()) {
            $clauses[] = $this->tenantPredicate();
            $params[] = $this->requireTenantId();
        }
        $needle = trim($needle);
        $needle = str_replace(['%', '_'], '', $needle);
        if ($needle !== '' && $likeColumns !== []) {
            $likes = [];
            $term = '%' . $needle . '%';
            foreach ($likeColumns as $column) {
                $likes[] = $this->qi($this->assertColumn($column)) . ' LIKE ?';
                $params[] = $term;
            }
            $clauses[] = '(' . implode(' OR ', $likes) . ')';
        }
        if ($this->table->softDelete) {
            $clauses[] = $this->deletedPredicate();
        }

        return [implode(' AND ', $clauses), $params];
    }

    private function assertColumn(string $name): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
            throw new DatabaseException('Invalid column name');
        }

        return $name;
    }

    private function qi(string $name): string
    {
        return $this->connection->quoteIdentifier($name);
    }
}
