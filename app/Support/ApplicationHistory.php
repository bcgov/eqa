<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Application history (application_events): who started the application and who moved each step
 * (status / stage), ticked a step check or changed a deadline, with the action they took.
 */
class ApplicationHistory
{
    public const TABLE = 'application_events';

    /** Columns whose changes are steps of the application. */
    public const TRACKED = [
        'status', 'workflow_stage',
        'receipt_confirmation', 'ready_for_review', 'fees_payment_received',
        'completion_due_date', 'changes_due_date', 'appeal_deadline',
    ];

    private const FLAGS = ['receipt_confirmation', 'ready_for_review', 'fees_payment_received'];

    /** @var array<string, true> */
    private static array $ready = [];

    /** @param  list<array<string, mixed>>  $rows */
    public static function recordCreated(Connection $connection, array $rows): void
    {
        if (! self::ready($connection)) {
            return;
        }
        $events = [];
        foreach ($rows as $row) {
            if (empty($row['crm_id'])) {
                continue;
            }
            $events[] = self::event((string) $row['crm_id'], AuditActor::action() ?? 'Application created', [
                'to_status' => $row['status'] ?? null,
                'to_stage' => $row['workflow_stage'] ?? null,
            ]);
        }
        if ($events !== []) {
            $connection->table(self::TABLE)->insert($events);
        }
    }

    /** Run the update, then record each affected application's tracked changes. */
    public static function trackUpdate(Builder $query, array $values, Closure $update): int
    {
        $tracked = array_intersect_key($values, array_flip(self::TRACKED));
        if ($tracked === [] || ! self::ready($query->getConnection())) {
            return $update();
        }

        $before = (clone $query)->get(array_merge(['crm_id'], array_keys($tracked)));
        $result = $update();

        $events = [];
        foreach ($before as $row) {
            $changes = [];
            foreach ($tracked as $column => $value) {
                $old = self::normalize($column, $row->{$column} ?? null);
                $new = self::normalize($column, $value);
                if ($old !== $new) {
                    $changes[$column] = [$old, $new];
                }
            }
            if ($changes === []) {
                continue;
            }
            $status = $changes['status'] ?? null;
            $stage = $changes['workflow_stage'] ?? null;
            unset($changes['status'], $changes['workflow_stage']);
            $events[] = self::event((string) $row->crm_id, AuditActor::action(), [
                'from_status' => $status[0] ?? null,
                'to_status' => $status[1] ?? null,
                'from_stage' => $stage[0] ?? null,
                'to_stage' => $stage[1] ?? null,
                'changes' => $changes !== [] ? json_encode($changes) : null,
            ]);
        }
        if ($events !== []) {
            $query->getConnection()->table(self::TABLE)->insert($events);
        }

        return $result;
    }

    /** @param  array<string, mixed>  $values */
    private static function event(string $applicationCrmId, ?string $action, array $values): array
    {
        return array_merge([
            'application_crm_id' => $applicationCrmId,
            'action' => $action,
            'from_status' => null,
            'to_status' => null,
            'from_stage' => null,
            'to_stage' => null,
            'changes' => null,
            'actor' => AuditActor::label(),
            'created_at' => Carbon::now('UTC'),
        ], $values);
    }

    private static function normalize(string $column, mixed $value): mixed
    {
        if (in_array($column, self::FLAGS, true)) {
            return in_array($value, [true, 1, '1', 't', 'true'], true);
        }
        if ($value === null || $value === '') {
            return null;
        }

        return str_ends_with($column, '_date') || $column === 'appeal_deadline' ? substr((string) $value, 0, 10) : (string) $value;
    }

    private static function ready(Connection $connection): bool
    {
        $key = $connection->getName();
        if (! isset(self::$ready[$key])) {
            if (! $connection->getSchemaBuilder()->hasTable(self::TABLE)) {
                return false;
            }
            self::$ready[$key] = true;
        }

        return true;
    }
}
