<?php

namespace Database\Seeders;

use App\Models\TarotCard;
use App\Support\Tarot\TarotDeckCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TarotCardSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (TarotDeckCatalog::cards() as $card) {
                $payload = [
                    'card_name' => $card['card_name'],
                    'arcana' => $card['arcana'],
                    'suit' => $card['suit'],
                    'number' => $card['number'],
                    'upright_meaning' => $card['upright_meaning'],
                    'reversed_meaning' => $card['reversed_meaning'],
                    'upright_keywords' => $card['upright_keywords'] ?? null,
                    'reversed_keywords' => $card['reversed_keywords'] ?? null,
                    'sort_order' => $card['sort_order'],
                ];

                // Only write image_path when the catalog supplies it explicitly.
                // Otherwise preserve any previously integrated artwork mapping.
                if (array_key_exists('image_path', $card)) {
                    $payload['image_path'] = $card['image_path'];
                }

                TarotCard::query()->updateOrCreate(
                    ['card_id' => $card['card_id']],
                    $payload
                );
            }
        });
    }
}
