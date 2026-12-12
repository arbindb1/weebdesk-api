<?php

namespace Database\Seeders\Data;

/** Truck-kun survival content. Card types: attack, defense, heal, trick. */
final class SurvivalData
{
    /** @return list<array{string, string, int, int, int, string}> name, anime, tier, hp, attack, weakness card type */
    public static function bosses(): array
    {
        return [
            ['Frieza', 'Dragon Ball', 1, 40, 6, 'defense'],
            ['Muzan Kibutsuji', 'Demon Slayer', 1, 45, 7, 'attack'],
            ['Madara Uchiha', 'Naruto', 2, 60, 9, 'trick'],
            ['Sosuke Aizen', 'Bleach', 2, 65, 9, 'attack'],
            ['Makima', 'Chainsaw Man', 2, 55, 10, 'trick'],
            ['Meruem', 'Hunter x Hunter', 3, 80, 11, 'heal'],
            ['Kaido', 'One Piece', 3, 90, 12, 'defense'],
            ['Ryomen Sukuna', 'Jujutsu Kaisen', 3, 100, 14, 'trick'],
        ];
    }

    /** @return list<array{string, string, int, int, string, string}> name, type, cost, power, description, themed character */
    public static function cards(): array
    {
        return [
            ['Rasengan', 'attack', 2, 8, 'Deal 8 damage.', 'Naruto Uzumaki'],
            ['Gomu Gomu Pistol', 'attack', 1, 4, 'Deal 4 damage.', 'Monkey D. Luffy'],
            ['Kamehameha', 'attack', 3, 12, 'Deal 12 damage.', 'Son Goku'],
            ['Getsuga Tensho', 'attack', 2, 9, 'Deal 9 damage.', 'Ichigo Kurosaki'],
            ['Total Concentration', 'attack', 2, 7, 'Deal 7 damage.', 'Tanjiro Kamado'],
            ['Susanoo Guard', 'defense', 2, 8, 'Block 8 damage.', 'Sasuke Uchiha'],
            ['Infinity', 'defense', 3, 12, 'Block 12 damage.', 'Satoru Gojo'],
            ['Alchemic Barrier', 'defense', 1, 4, 'Block 4 damage.', 'Edward Elric'],
            ['Titan Hardening', 'defense', 2, 7, 'Block 7 damage.', 'Eren Yeager'],
            ['Senzu Bean', 'heal', 1, 6, 'Restore 6 HP.', 'Son Goku'],
            ['Rumble Ball', 'heal', 2, 8, 'Restore 8 HP.', 'Tony Tony Chopper'],
            ['Medical Ninjutsu', 'heal', 2, 7, 'Restore 7 HP.', 'Sakura Haruno'],
            ['Return by Death', 'heal', 3, 15, 'Restore 15 HP.', 'Subaru Natsuki'],
            ['Death Note Entry', 'trick', 3, 14, 'Deal 14 damage that ignores blocks.', 'Light Yagami'],
            ['Geass Command', 'trick', 3, 10, 'The boss skips its next attack.', 'Lelouch Lamperouge'],
            ['Godspeed', 'trick', 2, 6, 'Deal 6 damage and dodge the next hit.', 'Killua Zoldyck'],
        ];
    }
}
