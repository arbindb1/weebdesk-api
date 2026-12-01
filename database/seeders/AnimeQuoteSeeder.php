<?php

namespace Database\Seeders;

use App\Models\Anime;
use App\Models\AnimeQuote;
use Illuminate\Database\Seeder;

/**
 * Quotes for the Blitz mode. Safe to run again: synced anime rows are left untouched.
 */
class AnimeQuoteSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::quotes() as [$malId, $title, $speaker, $quote]) {
            // Placeholder row if not synced yet; a later sync fills it in by mal_id.
            $anime = Anime::query()->firstOrCreate(['mal_id' => $malId], ['title' => $title]);

            AnimeQuote::query()->firstOrCreate(['anime_id' => $anime->id, 'quote' => $quote], ['speaker' => $speaker]);
        }
    }

    /** @return list<array{int, string, string, string}> anime mal_id, anime title, speaker, quote */
    private static function quotes(): array
    {
        return [
            [1535, 'Death Note', 'Light Yagami', "I'll take a potato chip... and eat it!"],
            [5114, 'Fullmetal Alchemist: Brotherhood', 'Edward Elric', 'A lesson without pain is meaningless.'],
            [21, 'One Piece', 'Monkey D. Luffy', "I'm going to be King of the Pirates!"],
            [20, 'Naruto', 'Kakashi Hatake', 'Those who break the rules are scum, but those who abandon their friends are worse than scum.'],
            [1735, 'Naruto: Shippuuden', 'Madara Uchiha', 'Wake up to reality!'],
            [16498, 'Shingeki no Kyojin', 'Eren Yeager', 'If you win, you live. If you lose, you die. If you do not fight, you cannot win.'],
            [1575, 'Code Geass: Hangyaku no Lelouch', 'Lelouch Lamperouge', 'The only ones who should kill are those who are prepared to be killed.'],
            [9253, 'Steins;Gate', 'Rintarou Okabe', 'El Psy Kongroo.'],
            [1, 'Cowboy Bebop', 'Spike Spiegel', 'Whatever happens, happens.'],
            [40748, 'Jujutsu Kaisen', 'Yuuji Itadori', "I don't know how I'll feel when I'm dead, but I don't want to regret the way I lived."],
            [30276, 'One Punch Man', 'Saitama', "I'm just a guy who's a hero for fun."],
            [2001, 'Tengen Toppa Gurren Lagann', 'Kamina', 'Believe in the me that believes in you!'],
            [269, 'Bleach', 'Sousuke Aizen', 'Admiration is the emotion furthest from understanding.'],
            [31964, 'Boku no Hero Academia', 'All Might', "It's fine now. Why? Because I am here!"],
            [30, 'Neon Genesis Evangelion', 'Shinji Ikari', "I mustn't run away."],
            [38000, 'Kimetsu no Yaiba', 'Giyuu Tomioka', "Don't ever give someone else the power of life and death over you!"],
            [967, 'Hokuto no Ken', 'Kenshirou', 'You are already dead.'],
            [813, 'Dragon Ball Z', 'Vegeta', "It's over 9000!"],
            [170, 'Slam Dunk', 'Mitsuyoshi Anzai', 'If you give up, the game is already over.'],
            [356, 'Fate/stay night', 'Shirou Emiya', 'People die if they are killed.'],
            [11061, 'Hunter x Hunter (2011)', 'Ging Freecss', 'You should enjoy the little detours to the fullest.'],
            [14719, 'JoJo no Kimyou na Bouken (TV)', 'Dio Brando', 'I reject my humanity, JoJo!'],
            [777, 'Hellsing Ultimate', 'Alucard', 'The bird of Hermes is my name, eating my wings to make me tame.'],
            [530, 'Bishoujo Senshi Sailor Moon', 'Usagi Tsukino', "In the name of the moon, I'll punish you!"],
            [235, 'Detective Conan', 'Conan Edogawa', 'There is always only one truth!'],
            [34572, 'Black Clover', 'Asta', 'Not giving up is my magic!'],
            [31240, 'Re:Zero kara Hajimeru Isekai Seikatsu', 'Subaru Natsuki', 'My name is Subaru Natsuki! I am the knight of the silver-haired half-elf, Emilia!'],
            [9756, 'Mahou Shoujo Madoka★Magica', 'Kyubey', 'Make a contract with me, and become a magical girl!'],
            [22319, 'Tokyo Ghoul', 'Yamori', "What's 1000 minus 7?"],
            [918, 'Gintama', 'Gintoki Sakata', 'If you have time to fantasize about a beautiful ending, then live beautifully until the end.'],
            [14719, 'JoJo no Kimyou na Bouken (TV)', 'Joutarou Kuujou', 'Yare yare daze.'],
            [16498, 'Shingeki no Kyojin', 'Erwin Smith', 'Dedicate your hearts!'],
            [38000, 'Kimetsu no Yaiba', 'Kyoujurou Rengoku', 'Set your heart ablaze.'],
            [40748, 'Jujutsu Kaisen', 'Satoru Gojou', 'Throughout Heaven and Earth, I alone am the honored one.'],
            [21, 'One Piece', 'Roronoa Zoro', 'Nothing happened.'],
            [20, 'Naruto', 'Naruto Uzumaki', 'Believe it!'],
            [813, 'Dragon Ball Z', 'Gokuu Son', 'Kamehameha!'],
            [31964, 'Boku no Hero Academia', 'Izuku Midoriya', 'Plus Ultra!'],
        ];
    }
}
