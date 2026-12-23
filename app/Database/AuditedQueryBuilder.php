<?php

declare(strict_types=1);

namespace App\Database;

use App\Support\ApplicationHistory;
use App\Support\AuditActor;
use Illuminate\Database\Query\Builder;

/**
 * Query builder that stamps created_by / updated_by on the audited tables, whichever code path
 * writes to them (query builder or Eloquent, web or scheduled job), and records the steps of an
 * application (status, stage, step checks and deadlines) on its history.
 */
class AuditedQueryBuilder extends Builder
{
    public const AUDITED_TABLES = ['institutions', 'dbas', 'applications', 'invoices'];

    /** @var array<string, true> tables known to have the audit columns (only "yes" is cached: a migration may add them later). */
    private static array $ready = [];

    public function insert(array $values)
    {
        $table = $this->auditedTable();
        if ($table === null || $values === []) {
            return parent::insert($values);
        }

        $values = $this->stampInsert($values);
        $result = parent::insert($values);
        if ($table === 'applications') {
            ApplicationHistory::recordCreated($this->connection, is_array(reset($values)) ? $values : [$values]);
        }

        return $result;
    }

    public function insertGetId(array $values, $sequence = null)
    {
        return parent::insertGetId($this->auditedTable() !== null ? $this->stampInsert($values) : $values, $sequence);
    }

    public function insertOrIgnore(array $values)
    {
        return parent::insertOrIgnore($this->auditedTable() !== null && $values !== [] ? $this->stampInsert($values) : $values);
    }

    public function update(array $values)
    {
        $table = $this->auditedTable();
        if ($table === null) {
            return parent::update($values);
        }

        $values += ['updated_by' => AuditActor::label()];
        if ($table !== 'applications') {
            return parent::update($values);
        }

        return ApplicationHistory::trackUpdate($this, $values, fn () => parent::update($values));
    }

    /** @param  array<mixed>  $values  one row or a list of rows */
    private function stampInsert(array $values): array
    {
        $actor = AuditActor::label();
        $stamp = fn (array $row): array => $row + ['created_by' => $actor, 'updated_by' => $actor];

        return is_array(reset($values)) ? array_map($stamp, $values) : $stamp($values);
    }

    /** The audited table this query writes to, once its audit columns exist. */
    private function auditedTable(): ?string
    {
        if (! is_string($this->from)) {
            return null;
        }
        $table = strtolower(preg_split('/\s+/', trim($this->from))[0]);
        if (! in_array($table, self::AUDITED_TABLES, true)) {
            return null;
        }

        $key = $this->connection->getName().'.'.$table;
        if (! isset(self::$ready[$key])) {
            if (! $this->connection->getSchemaBuilder()->hasColumn($table, 'updated_by')) {
                return null;
            }
            self::$ready[$key] = true;
        }

        return $table;
    }
}
