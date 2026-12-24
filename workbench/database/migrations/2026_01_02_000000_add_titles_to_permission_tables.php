<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Many apps keep a display name next to the role and permission names. The
// workbench has one, so the tests can cover config('access-center.label_columns').
return new class extends Migration
{
    public function up(): void
    {
        foreach (['roles', 'permissions'] as $table) {
            Schema::table($table, static function (Blueprint $table): void {
                $table->string('title')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['roles', 'permissions'] as $table) {
            Schema::table($table, static function (Blueprint $table): void {
                $table->dropColumn('title');
            });
        }
    }
};
