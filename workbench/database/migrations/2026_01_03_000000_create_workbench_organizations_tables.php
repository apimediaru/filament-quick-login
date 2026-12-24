<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workbench_organizations', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('workbench_memberships', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('workbench_users')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('workbench_organizations')->cascadeOnDelete();
            $table->primary(['user_id', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workbench_memberships');
        Schema::dropIfExists('workbench_organizations');
    }
};
