<?php

namespace Database\Seeders;

use App\Models\GatekeeperId;
use App\Services\ArcadePoolService;
use Database\Seeders\Concerns\ResolvesCharacterArt;
use Database\Seeders\Data\GatekeeperData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Gatekeeper ID deck. Keyed by slug, so it is safe to run again with --force. */
class GatekeeperSeeder extends Seeder
{
    use ResolvesCharacterArt;

    public function run(): void
    {
        foreach (GatekeeperData::all() as [$name, $anime, $affiliation, $role, $verdict, $reason]) {
            [$characterId, $image] = $this->artFor($name);

            GatekeeperId::updateOrCreate(['slug' => Str::slug($name)], [
                'name' => $name,
                'anime_title' => $anime,
                'character_id' => $characterId,
                'image_url' => $image,
                'fields' => ['affiliation' => $affiliation, 'role' => $role],
                'verdict' => $verdict,
                'reason' => $reason,
            ]);
        }

        ArcadePoolService::flush();
    }
}
