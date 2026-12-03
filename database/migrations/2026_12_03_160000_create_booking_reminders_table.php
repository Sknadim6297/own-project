<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('booking_reminders')) {
            return;
        }

        Schema::create('booking_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('booking_timedate_id');
            $table->string('recipient_type', 32); // customer|professional|admin
            $table->string('recipient_email')->nullable();
            $table->string('channel', 32)->default('email'); // email|database
            $table->unsignedInteger('offset_minutes');
            $table->timestamp('remind_at');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['booking_timedate_id', 'recipient_type', 'channel', 'offset_minutes'],
                'booking_reminders_unique_pending'
            );
            $table->index(['remind_at', 'sent_at', 'cancelled_at'], 'booking_reminders_due_idx');
            $table->index(['booking_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_reminders');
    }
};
