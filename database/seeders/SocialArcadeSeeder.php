<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\Character;
use App\Models\KbcTrio;
use App\Models\WyrPrompt;
use Illuminate\Database\Seeder;

/**
 * Keep, Bench, Cut trios and Would You Rather dilemmas. Safe to run again: vote
 * counts and synced anime and character rows are left untouched.
 */
class SocialArcadeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::trios() as [$title, $animeMalId, $animeTitle, $members]) {
            // Placeholder rows if not synced yet; a later sync fills them in by mal_id.
            $anime = Anime::query()->firstOrCreate(['mal_id' => $animeMalId], ['title' => $animeTitle]);

            $ids = [];
            foreach ($members as $malId => $name) {
                $ids[] = Character::query()->firstOrCreate(['mal_id' => $malId], ['anime_id' => $anime->id, 'name' => $name])->id;
            }

            KbcTrio::query()->firstOrCreate(['title' => $title], ['character_ids' => $ids]);
        }

        foreach (self::dilemmas() as [$a, $b]) {
            WyrPrompt::query()->firstOrCreate(['option_a' => $a, 'option_b' => $b]);
        }
    }

    /** @return list<array{string, int, string, array<int, string>}> title, anime mal_id, anime title, character mal_id => name */
    private static function trios(): array
    {
        return [
            ['Death Note Minds', 1535, 'Death Note', [80 => 'Light Yagami', 71 => 'L Lawliet', 835 => 'Misa Amane']],
            ['Code Geass Rebels', 1575, 'Code Geass: Hangyaku no Lelouch', [417 => 'Lelouch Lamperouge', 1111 => 'C.C.', 559 => 'Suzaku Kururugi']],
            ['Survey Corps', 16498, 'Shingeki no Kyojin', [40882 => 'Eren Yeager', 40881 => 'Mikasa Ackerman', 45627 => 'Levi']],
            ['Straw Hat Fighters', 21, 'One Piece', [40 => 'Monkey D. Luffy', 62 => 'Roronoa Zoro', 305 => 'Sanji']],
            ['Team 7', 20, 'Naruto', [17 => 'Naruto Uzumaki', 13 => 'Sasuke Uchiha', 145 => 'Sakura Haruno']],
            ['Amestris Finest', 5114, 'Fullmetal Alchemist: Brotherhood', [11 => 'Edward Elric', 68 => 'Roy Mustang', 63 => 'Winry Rockbell']],
            ['Hunter Exam Friends', 11061, 'Hunter x Hunter (2011)', [30 => 'Gon Freecss', 27 => 'Killua Zoldyck', 28 => 'Kurapika']],
            ['Bebop Crew', 1, 'Cowboy Bebop', [1 => 'Spike Spiegel', 2 => 'Faye Valentine', 3 => 'Jet Black']],
            ['Future Gadget Lab', 9253, 'Steins;Gate', [35252 => 'Rintarou Okabe', 34470 => 'Kurisu Makise', 35253 => 'Mayuri Shiina']],
            ['Roswaal Mansion', 31240, 'Re:Zero kara Hajimeru Isekai Seikatsu', [118763 => 'Rem', 118765 => 'Ram', 118737 => 'Emilia']],
            ['Jujutsu First Years', 40748, 'Jujutsu Kaisen', [163847 => 'Yuuji Itadori', 164470 => 'Megumi Fushiguro', 164472 => 'Nobara Kugisaki']],
            ['Hero Association', 30276, 'One Punch Man', [73935 => 'Saitama', 73979 => 'Genos', 81929 => 'Tatsumaki']],
        ];
    }

    /** @return list<array{string, string}> */
    private static function dilemmas(): array
    {
        return [
            ['Own a Death Note', 'Have the power of Geass'],
            ['Eat a Devil Fruit and never swim again', 'Train Haki for ten years'],
            ['Join the Survey Corps', 'Join the Demon Slayer Corps'],
            ['Live in the world of Pokémon', 'Live in the world of Digimon'],
            ['Be reincarnated as a slime', 'Return by death like Subaru'],
            ['Have the Sharingan', 'Have the Byakugan'],
            ['Attend U.A. High School', 'Attend Tokyo Jujutsu High'],
            ['Sail with the Straw Hats', 'Fly with the Bebop crew'],
            ['Be as strong as Saitama but always bored', 'Be as weak as Mumen Rider but admired'],
            ['Perform alchemy with equivalent exchange', 'Use Nen with a strict vow'],
            ['Send one text to your past self', 'See one day of your future'],
            ['Have Gojo as your teacher', 'Have Kakashi as your teacher'],
            ['Pilot an Evangelion', 'Pilot a Gundam'],
            ['Be trapped in Sword Art Online', 'Be trapped in the world of No Game No Life'],
            ["Eat at Soma's diner for life", "Eat Sanji's cooking for life"],
            ['Have a Stand', 'Have a Zanpakuto'],
            ['Forget your favorite anime entirely', 'Never watch a new anime again'],
            ['Watch only subbed anime', 'Watch only dubbed anime'],
            ['Wait years for the next season', 'Get it now with rushed animation'],
            ['Binge a 1000-episode series', 'Watch 40 different 25-episode series'],
        ];
    }
}
