<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workbench_users', function (Blueprint $table): void {
            $table->string('username')->nullable()->index();
            $table->string('phone')->nullable()->index();
        });

        Schema::table('workbench_organizations', function (Blueprint $table): void {
            $table->string('slug')->nullable()->unique();
        });

        Schema::table('workbench_memberships', function (Blueprint $table): void {
            $table->boolean('listed')->default(true);
            $table->boolean('allowed')->default(true);
            $table->json('roles')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workbench_memberships', fn (Blueprint $table) => $table->dropColumn(['listed', 'allowed', 'roles']));
        Schema::table('workbench_organizations', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
        Schema::table('workbench_users', function (Blueprint $table): void {
            $table->dropIndex(['username']);
            $table->dropIndex(['phone']);
            $table->dropColumn(['username', 'phone']);
        });
    }
};
