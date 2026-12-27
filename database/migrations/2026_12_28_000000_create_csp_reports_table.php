<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        $connection = config('csp-reports.database.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    public function up(): void
    {
        Schema::create($this->table(), function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->string('type', 32)->index();
            $table->string('subtype', 128)->nullable();
            $table->string('document_url', 2048)->nullable();
            $table->string('blocked_url', 512)->nullable();
            $table->string('effective_directive', 64)->nullable();
            $table->string('disposition', 16)->nullable();
            $table->string('source_file', 2048)->nullable();
            $table->unsignedInteger('line_number')->nullable();
            $table->unsignedInteger('column_number')->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('user_agent_family', 32)->nullable();
            $table->string('sample', 255)->nullable();
            $table->json('body')->nullable();
            $table->unsignedBigInteger('occurrences')->default(1);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists($this->table());
    }

    private function table(): string
    {
        $table = config('csp-reports.database.table');

        return is_string($table) && $table !== '' ? $table : 'csp_reports';
    }
};
