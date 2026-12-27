<?php

namespace App\Support\PassAndPlay;

use Illuminate\Support\Str;

/** Curated Forehead Charades cards: [label, subtitle, hint, tag]. */
class CharadesBank
{
    /** Which curated tags feed each deck (DB cards are added by the service). */
    public const DECK_TAGS = [
        'popular_anime' => ['anime'],
        'shonen_hits' => ['attack'],
        'anime_characters' => ['character'],
        'studios_and_tropes' => ['trope', 'moment', 'studio'],
        'mixed_all' => ['anime', 'attack', 'character', 'trope', 'moment', 'studio'],
    ];

    /** @return list<array{id:string, label:string, subtitle:string, hint:string, category_tag:string, image_url:null}> */
    public static function cards(): array
    {
        return array_map(fn (array $c) => [
            'id' => 's-'.Str::slug($c[0]),
            'label' => $c[0],
            'subtitle' => $c[1],
            'hint' => $c[2],
            'category_tag' => $c[3],
            'image_url' => null,
        ], self::RAW);
    }

    private const RAW = [
        // Characters
        ['Gojo Satoru', 'Jujutsu Kaisen', 'Blindfolded teacher, "the strongest"', 'character'],
        ['Naruto Uzumaki', 'Naruto', 'Orange jumpsuit, wants to be Hokage', 'character'],
        ['Monkey D. Luffy', 'One Piece', 'Rubber body, straw hat', 'character'],
        ['Son Goku', 'Dragon Ball', 'Spiky hair, loves fighting and food', 'character'],
        ['Light Yagami', 'Death Note', 'Writes names in a notebook', 'character'],
        ['Levi Ackerman', 'Attack on Titan', 'Short, clean, deadly with blades', 'character'],
        ['Saitama', 'One Punch Man', 'Bald hero, bored of winning', 'character'],
        ['Sailor Moon', 'Sailor Moon', 'Twin buns, fights "in the name of the moon"', 'character'],
        ['Pikachu', 'Pokémon', 'Yellow electric mouse', 'character'],
        ['Totoro', 'My Neighbor Totoro', 'Giant fluffy forest spirit', 'character'],
        ['Zero Two', 'Darling in the FranXX', 'Pink hair, horns, "Darling"', 'character'],
        ['Tanjiro Kamado', 'Demon Slayer', 'Scar, hanafuda earrings, carries his sister', 'character'],
        ['Spike Spiegel', 'Cowboy Bebop', 'Lanky bounty hunter, "See you space cowboy"', 'character'],
        ['Edward Elric', 'Fullmetal Alchemist', 'Short, automail arm, hates being called small', 'character'],
        ['Killua Zoldyck', 'Hunter x Hunter', 'White hair, assassin kid with lightning', 'character'],
        // Attacks
        ['Kamehameha', 'Dragon Ball', 'Hands cupped at the hip, then BLAST', 'attack'],
        ['Rasengan', 'Naruto', 'Spinning ball of chakra in your palm', 'attack'],
        ['Bankai', 'Bleach', 'Final sword release', 'attack'],
        ['Super Saiyan Transformation', 'Dragon Ball Z', 'Scream while your hair turns gold', 'attack'],
        ['Domain Expansion', 'Jujutsu Kaisen', 'Cross your fingers and trap everyone', 'attack'],
        ['Chidori', 'Naruto', 'Lightning in the hand, sounds like birds', 'attack'],
        ['Gomu Gomu Pistol', 'One Piece', 'Stretch your arm and punch far', 'attack'],
        ['Water Breathing', 'Demon Slayer', 'Slash with flowing water', 'attack'],
        ['Hollow Purple', 'Jujutsu Kaisen', 'Red and blue collide', 'attack'],
        ['Serious Punch', 'One Punch Man', 'Ends everything in one hit', 'attack'],
        // Tropes
        ['Tsundere', 'Anime trope', 'Cold and mean outside, soft inside', 'trope'],
        ['Yandere', 'Anime trope', 'Sweet love that turns scary', 'trope'],
        ['Truck-kun', 'Isekai trope', 'The vehicle that sends you to another world', 'trope'],
        ['Tournament Arc', 'Shonen trope', 'Everyone fights in brackets', 'trope'],
        ['Beach Episode', 'Anime trope', 'Swimsuits, watermelon, volleyball', 'trope'],
        ['Hot Spring Episode', 'Anime trope', 'Steam, towels, and peeping', 'trope'],
        ['Training Montage', 'Shonen trope', 'Get stronger fast with music', 'trope'],
        ['Power of Friendship', 'Shonen trope', 'Believe in your nakama and win', 'trope'],
        ['Filler Episode', 'Anime trope', 'Nothing important happens', 'trope'],
        ['Nosebleed', 'Anime trope', 'The classic reaction to a surprise', 'trope'],
        ['Senpai Notice Me', 'Romance trope', 'Hide behind a wall and blush', 'trope'],
        ['Mecha Pilot', 'Anime trope', 'Strap in and shout the robot\'s name', 'trope'],
        // Moments
        ['Naruto Run', 'Iconic moment', 'Arms straight back, head forward', 'moment'],
        ['Titan Transformation', 'Attack on Titan', 'Bite your hand, lightning, steam', 'moment'],
        ['Magical Girl Transformation', 'Iconic moment', 'Spin, sparkle, new outfit', 'moment'],
        ['Villain Monologue', 'Iconic moment', 'Explain the whole plan out loud', 'moment'],
        ['Dramatic Flashback', 'Iconic moment', 'Stare into the distance, wind blows', 'moment'],
        ['Eating a Potato Chip', 'Death Note', '"And I\'ll eat it!"', 'moment'],
        ['Surprised "Nani?!"', 'Iconic moment', 'Jaw drops and shock lines appear', 'moment'],
        ['Fake Death Comeback', 'Iconic moment', 'You thought they were gone, but no', 'moment'],
        ['Giant Sweatdrop', 'Iconic moment', 'Awkward moment, one big drop', 'moment'],
        // Studios
        ['Studio Ghibli', 'Animation studio', 'Spirited Away, Totoro, Mononoke', 'studio'],
        ['MAPPA', 'Animation studio', 'Jujutsu Kaisen, Chainsaw Man', 'studio'],
        ['ufotable', 'Animation studio', 'Demon Slayer fire and water', 'studio'],
        ['Kyoto Animation', 'Animation studio', 'K-On!, Violet Evergarden', 'studio'],
        // Titles
        ['One Piece', 'Anime', 'Pirates hunting for a treasure', 'anime'],
        ['Attack on Titan', 'Anime', 'Giants outside the walls', 'anime'],
        ['Spy x Family', 'Anime', 'Fake family: spy, assassin, telepath', 'anime'],
        ['Demon Slayer', 'Anime', 'Sword-wielding siblings vs demons', 'anime'],
        ['Death Note', 'Anime', 'A notebook that kills', 'anime'],
        ['Pokémon', 'Anime', 'Gotta catch them all', 'anime'],
        ['Dragon Ball Z', 'Anime', 'Saiyans and giant energy blasts', 'anime'],
        ['Fullmetal Alchemist', 'Anime', 'Equivalent exchange', 'anime'],
        ['Cowboy Bebop', 'Anime', 'Space bounty hunters and jazz', 'anime'],
        ['Spirited Away', 'Anime film', 'Bathhouse for spirits', 'anime'],
        ['Your Name', 'Anime film', 'Body-swap and a comet', 'anime'],
        ['Haikyuu!!', 'Anime', 'Tiny spiker who loves volleyball', 'anime'],
    ];
}
