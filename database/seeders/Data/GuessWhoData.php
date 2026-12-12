<?php

namespace Database\Seeders\Data;

/**
 * 24 more Guess Who characters (GuessWhoCharacterSeeder has 24, so 48 in total). Trait bits follow
 * GuessWhoCharacter::TRAITS: sword, white hair, dark hair, villain, energy/magic, mask/glasses,
 * leader, died in canon, female, teen hero, scar/mark, super strength. Every vector is unique.
 */
final class GuessWhoData
{
    /** @return list<array{string, string, string}> name, anime, 12 trait bits */
    public static function all(): array
    {
        return [
            ['Sakura Haruno', 'Naruto', '000010001111'],
            ['Madara Uchiha', 'Naruto', '001110110001'],
            ['Toshiro Hitsugaya', 'Bleach', '110010100100'],
            ['Gintoki Sakata', 'Gintama', '110000000001'],
            ['Gaara', 'Naruto', '000010100110'],
            ['Makima', 'Chainsaw Man', '000110111000'],
            ['All Might', 'My Hero Academia', '000010000011'],
            ['Erwin Smith', 'Attack on Titan', '100000110000'],
            ['Frieren', 'Frieren: Beyond Journey\'s End', '010010001000'],
            ['Yor Forger', 'Spy x Family', '001000001001'],
            ['Griffith', 'Berserk', '110110100000'],
            ['Frieza', 'Dragon Ball', '000110110001'],
            ['Kirito', 'Sword Art Online', '101000000100'],
            ['Asuka Langley Soryu', 'Neon Genesis Evangelion', '000000001100'],
            ['Shigeo Kageyama', 'Mob Psycho 100', '001010000100'],
            ['Inosuke Hashibira', 'Demon Slayer', '101011000101'],
            ['Shanks', 'One Piece', '100010100011'],
            ['Ryomen Sukuna', 'Jujutsu Kaisen', '000110010011'],
            ['Roy Mustang', 'Fullmetal Alchemist: Brotherhood', '001010100000'],
            ['Portgas D. Ace', 'One Piece', '001010110010'],
            ['Edward Newgate', 'One Piece', '010010110011'],
            ['Marshall D. Teach', 'One Piece', '001110100001'],
            ['Jotaro Kujo', 'JoJo no Kimyou na Bouken', '001010000101'],
            ['Dio Brando', 'JoJo no Kimyou na Bouken', '000110110011'],
        ];
    }
}
