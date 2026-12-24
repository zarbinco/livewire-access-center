<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Labels, descriptions, colours and icons of roles. The roles table of
// spatie/laravel-permission must exist first.
return new class extends Migration
{
    public function up(): void
    {
        $table = (string) config('access-center.role_details.table', 'access_center_roles');

        if (Schema::hasTable($table)) {
            return;
        }

        Schema::create($table, static function (Blueprint $table): void {
            $table->foreignId('role_id')
                ->primary()
                ->constrained((string) config('permission.table_names.roles', 'roles'))
                ->cascadeOnDelete();
            $table->string('label')->nullable();
            $table->text('description')->nullable();
            $table->string('color', 7)->nullable();
            $table->string('icon', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((string) config('access-center.role_details.table', 'access_center_roles'));
    }
};
