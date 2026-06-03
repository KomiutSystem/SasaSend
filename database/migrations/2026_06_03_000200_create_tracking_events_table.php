<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();

            // Tenant FK (BelongsToProvider requirement — right after id)
            $table->foreignId('provider_id')->constrained()->cascadeOnDelete();
            $table->index('provider_id');

            $table->foreignId('parcel_id')->constrained()->cascadeOnDelete();
            $table->index('parcel_id');

            // What happened
            $table->string('type');           // e.g. 'state_changed', 'note_added'

            // Who acted (polymorphic — User, Rider, System, …)
            $table->nullableMorphs('actor');

            $table->string('location')->nullable();
            $table->text('note')->nullable();

            // When it actually happened (may differ from created_at for imports)
            $table->timestamp('occurred_at');

            $table->timestamps();

            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
    }
};
