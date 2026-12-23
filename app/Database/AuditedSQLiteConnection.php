<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\SQLiteConnection;

class AuditedSQLiteConnection extends SQLiteConnection
{
    public function query()
    {
        return new AuditedQueryBuilder($this, $this->getQueryGrammar(), $this->getPostProcessor());
    }
}
