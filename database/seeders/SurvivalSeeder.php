<?php

namespace Database\Seeders;

use App\Models\SurvivalBoss;
use App\Models\SurvivalCard;
use App\Services\ArcadePoolService;
use Database\Seeders\Concerns\ResolvesCharacterArt;
use Database\Seeders\Data\SurvivalData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Truck-kun survival bosses and cards. Keyed by slug, so it is safe to run again with --force. */
class SurvivalSeeder extends Seeder
{
    use ResolvesCharacterArt;

    public function run(): void
    {
        foreach (SurvivalData::bosses() as [$name, $anime, $tier, $hp, $attack, $weakness]) {
            [$characterId, $image] = $this->artFor($name);

            SurvivalBoss::updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'anime_title' => $anime,
                'character_id' => $characterId,
                'image_url' => $image,
                'tier' => $tier,
                'hp' => $hp,
                'attack' => $attack,
                'weakness' => $weakness,
            ]);
        }

        foreach (SurvivalData::cards() as [$name, $type, $cost, $power, $description, $source]) {
            [$characterId, $image] = $this->artFor($source);

            SurvivalCard::updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'type' => $type,
                'cost' => $cost,
                'power' => $power,
                'description' => $description,
                'source_name' => $source,
                'character_id' => $characterId,
                'image_url' => $image,
            ]);
        }

        ArcadePoolService::flush();
    }
}
