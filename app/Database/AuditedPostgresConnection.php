<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\PostgresConnection;

class AuditedPostgresConnection extends PostgresConnection
{
    public function query()
    {
        return new AuditedQueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }
}
