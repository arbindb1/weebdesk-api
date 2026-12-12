<?php

namespace Database\Seeders;

use App\Models\GuessWhoCharacter;
use Illuminate\Database\Seeder;

/**
 * Guess Who board pool. image_url values are MAL CDN character images, checked
 * against each character's MyAnimeList page when this seeder was written.
 */
class GuessWhoCharacterSeeder extends Seeder
{
    public function run(): void
    {
        // Trait bits follow GuessWhoCharacter::TRAITS: sword, white hair, dark hair, villain,
        // energy/magic, mask/glasses, leader, died in canon, female, teen hero, scar/mark, super strength.
        $characters = [
            ['Naruto Uzumaki', 'Naruto', '2/284121', '000010100111'],
            ['Sasuke Uchiha', 'Naruto', '9/131317', '101110000110'],
            ['Kakashi Hatake', 'Naruto', '7/284129', '010011100010'],
            ['Itachi Uchiha', 'Naruto', '9/284122', '001110010010'],
            ['Monkey D. Luffy', 'One Piece', '9/310307', '001010100111'],
            ['Roronoa Zoro', 'One Piece', '3/100534', '100010000011'],
            ['Son Goku', 'Dragon Ball', '15/72546', '001010010001'],
            ['Vegeta', 'Dragon Ball', '14/86185', '001010110001'],
            ['Light Yagami', 'Death Note', '6/63870', '000100110000'],
            ['L Lawliet', 'Death Note', '10/249647', '001000110000'],
            ['Levi Ackerman', 'Attack on Titan', '2/241413', '101000100011'],
            ['Eren Yeager', 'Attack on Titan', '10/216895', '001100010101'],
            ['Mikasa Ackerman', 'Attack on Titan', '9/215563', '101000011111'],
            ['Edward Elric', 'Fullmetal Alchemist', '9/72533', '000010000100'],
            ['Saitama', 'One-Punch Man', '11/294388', '000000000001'],
            ['Killua Zoldyck', 'Hunter x Hunter', '2/327920', '010010000100'],
            ['Satoru Gojo', 'Jujutsu Kaisen', '15/422168', '010011010000'],
            ['Lelouch Lamperouge', 'Code Geass', '8/406163', '001111110000'],
            ['Tanjiro Kamado', 'Demon Slayer', '6/386735', '101010000110'],
            ['Ichigo Kurosaki', 'Bleach', '3/512788', '100011000100'],
            ['Guts', 'Berserk', '13/284125', '101000000011'],
            ['Spike Spiegel', 'Cowboy Bebop', '11/516853', '001000000000'],
            ['Rukia Kuchiki', 'Bleach', '2/78215', '101010001000'],
            ['Rem', 'Re:Zero', '9/311327', '000010001001'],
        ];

        foreach ($characters as [$name, $anime, $image, $bits]) {
            $traits = [];
            foreach (GuessWhoCharacter::TRAITS as $i => $key) {
                $traits[$key] = $bits[$i] === '1';
            }

            GuessWhoCharacter::updateOrCreate(['name' => $name], [
                'anime_title' => $anime,
                'image_url' => "https://cdn.myanimelist.net/images/characters/{$image}.jpg",
                'traits_json' => $traits,
            ]);
        }
    }
}
