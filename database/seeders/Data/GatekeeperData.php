<?php

namespace Database\Seeders\Data;

/** Gatekeeper ID cards. Every claim is a canon fact (admit) or a canon contradiction (deny). */
final class GatekeeperData
{
    /** @return list<array{string, string, string, string, string, string}> name, anime, affiliation, role, verdict, reason */
    public static function all(): array
    {
        return [
            ['Naruto Uzumaki', 'Naruto', 'Hidden Leaf Village', 'Genin', 'admit', 'Naruto is a ninja of the Hidden Leaf Village.'],
            ['Monkey D. Luffy', 'One Piece', 'Straw Hat Pirates', 'Captain', 'admit', 'Luffy is the captain of the Straw Hat Pirates.'],
            ['Levi Ackerman', 'Attack on Titan', 'Survey Corps', 'Captain', 'admit', 'Levi is a Survey Corps captain.'],
            ['Edward Elric', 'Fullmetal Alchemist', 'State Military', 'State Alchemist', 'admit', 'Edward is a State Alchemist, the Fullmetal Alchemist.'],
            ['Tanjiro Kamado', 'Demon Slayer', 'Demon Slayer Corps', 'Demon Slayer', 'admit', 'Tanjiro joins the Demon Slayer Corps.'],
            ['Satoru Gojo', 'Jujutsu Kaisen', 'Tokyo Jujutsu High', 'Teacher', 'admit', 'Gojo teaches at Tokyo Jujutsu High.'],
            ['Lelouch Lamperouge', 'Code Geass', 'Black Knights', 'Leader', 'admit', 'Lelouch leads the Black Knights as Zero.'],
            ['Rem', 'Re:Zero', 'Roswaal Mansion', 'Maid', 'admit', 'Rem is a maid at the Roswaal Mansion.'],
            ['Roronoa Zoro', 'One Piece', 'Marines', 'Swordsman', 'deny', 'Zoro is a Straw Hat Pirate, not a Marine.'],
            ['Sasuke Uchiha', 'Naruto', 'Hidden Mist Village', 'Ninja', 'deny', 'Sasuke comes from the Hidden Leaf Village.'],
            ['Vegeta', 'Dragon Ball', 'Namekian Elders', 'Warrior', 'deny', 'Vegeta is a Saiyan, not a Namekian.'],
            ['Mikasa Ackerman', 'Attack on Titan', 'Garrison Regiment', 'Soldier', 'deny', 'Mikasa serves in the Survey Corps.'],
            ['Killua Zoldyck', 'Hunter x Hunter', 'Phantom Troupe', 'Hunter', 'deny', 'Killua is a Zoldyck and a Hunter, never a Phantom Troupe member.'],
            ['Ichigo Kurosaki', 'Bleach', 'Espada', 'Soul Reaper', 'deny', 'Ichigo is a Substitute Soul Reaper, not an Espada.'],
            ['L Lawliet', 'Death Note', 'Shinigami Realm', 'Detective', 'deny', 'L is a human detective, not a Shinigami.'],
            ['Saitama', 'One-Punch Man', 'Monster Association', 'Hero', 'deny', 'Saitama is a Hero Association hero, not a monster.'],
        ];
    }
}
