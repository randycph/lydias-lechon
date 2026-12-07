<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->timestamp('occurred_at')->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name')->nullable();
            $table->unsignedBigInteger('session_owner_id')->nullable()->index();
            $table->string('session_id')->nullable()->index();
            $table->string('event_type')->index();
            $table->text('description');
            $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable();
            $table->string('reference')->nullable()->index();
            $table->string('route_name')->nullable();
            $table->string('http_method', 10)->nullable();
            $table->text('url')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
