<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('yuktione_settings')) {
            return;
        }

        Schema::create('yuktione_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $now = now();
        $defaults = [
            [
                'key' => 'category_enquiry_whatsapp_number',
                'value' => (string) config('yuktione.category_enquiry_whatsapp.number', '919064188500'),
            ],
            [
                'key' => 'category_enquiry_whatsapp_message',
                'value' => (string) config('yuktione.category_enquiry_whatsapp.message'),
            ],
        ];

        foreach ($defaults as $row) {
            DB::table('yuktione_settings')->insert([
                'key' => $row['key'],
                'value' => $row['value'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('yuktione_settings');
    }
};