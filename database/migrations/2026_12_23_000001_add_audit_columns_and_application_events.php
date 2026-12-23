<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Who created / last modified institutions, DBAs, applications and invoices (stamped by
// App\Database\AuditedQueryBuilder), and the application history: who took each step.
// Records migrated from the CRM keep these empty.
return new class extends Migration
{
    private const TABLES = ['institutions', 'dbas', 'applications', 'invoices'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (! Schema::hasTable($name)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) use ($name): void {
                if (! Schema::hasColumn($name, 'created_by')) {
                    $table->string('created_by')->nullable();
                }
                if (! Schema::hasColumn($name, 'updated_by')) {
                    $table->string('updated_by')->nullable();
                }
            });
        }

        if (! Schema::hasTable('application_events')) {
            Schema::create('application_events', function (Blueprint $table): void {
                $table->id();
                $table->string('application_crm_id')->index();
                $table->string('action')->nullable();
                $table->string('from_status')->nullable();
                $table->string('to_status')->nullable();
                $table->string('from_stage')->nullable();
                $table->string('to_stage')->nullable();
                $table->text('changes')->nullable();
                $table->string('actor');
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('application_events');
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'updated_by')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['created_by', 'updated_by']));
            }
        }
    }
};
