<?php

namespace App\Support\PassAndPlay;

use Illuminate\Support\Str;

/** Curated Pass the Bomb prompts: [prompt, [examples], difficulty, tag]. */
class BombPromptBank
{
    public const PACKS = [
        'classic' => ['min' => 12, 'max' => 28, 'label' => 'Classic', 'description' => 'Friendly prompts, longer fuse.'],
        'hardcore' => ['min' => 8, 'max' => 18, 'label' => 'Hardcore', 'description' => 'Tougher prompts, shorter fuse.'],
        'genre_chaos' => ['min' => 10, 'max' => 22, 'label' => 'Genre Chaos', 'description' => 'Genre and studio chaos, live from the anime catalog.'],
    ];

    /** @return list<array{id:string, prompt:string, example_answers:list<string>, difficulty:string, category_tag:string}> */
    public static function prompts(): array
    {
        return array_map(fn (array $p) => [
            'id' => 'b-'.Str::slug(mb_substr($p[0], 0, 60)),
            'prompt' => $p[0],
            'example_answers' => $p[1],
            'difficulty' => $p[2],
            'category_tag' => $p[3],
        ], self::RAW);
    }

    private const RAW = [
        // easy
        ['Name an anime character with white hair', ['Gojo Satoru', 'Kakashi', 'Killua'], 'easy', 'characters'],
        ['Name a Shonen Jump anime', ['One Piece', 'Naruto', 'Bleach'], 'easy', 'shonen'],
        ['Name a character who uses a sword', ['Zoro', 'Tanjiro', 'Ichigo'], 'easy', 'characters'],
        ['Name an isekai anime', ['Re:Zero', 'Overlord', 'Sword Art Online'], 'easy', 'genre'],
        ['Name a famous anime villain', ['Frieza', 'Madara', 'Muzan'], 'easy', 'villains'],
        ['Name an anime opening everyone knows', ['Gurenge', 'Cruel Angel\'s Thesis', 'Unravel'], 'easy', 'music'],
        ['Name a Studio Ghibli film', ['Spirited Away', 'Totoro', 'Princess Mononoke'], 'easy', 'studios'],
        ['Name a Pokémon', ['Pikachu', 'Charizard', 'Eevee'], 'easy', 'characters'],
        ['Name an anime with ninjas', ['Naruto', 'Boruto', 'Ninja Scroll'], 'easy', 'genre'],
        ['Name a Dragon Ball character', ['Vegeta', 'Piccolo', 'Gohan'], 'easy', 'characters'],
        ['Name an anime with pirates', ['One Piece', 'Black Lagoon', 'Vinland Saga'], 'easy', 'genre'],
        ['Name an anime about sports', ['Haikyuu!!', 'Kuroko no Basket', 'Slam Dunk'], 'easy', 'genre'],
        ['Name a Straw Hat Pirate', ['Luffy', 'Zoro', 'Nami'], 'easy', 'characters'],
        ['Name an anime with a robot or mecha', ['Gundam', 'Evangelion', 'Gurren Lagann'], 'easy', 'genre'],
        // medium
        ['Name an anime where the MC dies in Episode 1', ['Re:Zero', 'Tokyo Ghoul', 'That Time I Got Reincarnated as a Slime'], 'medium', 'tropes'],
        ['Name a MAPPA or ufotable anime', ['Jujutsu Kaisen', 'Demon Slayer', 'Chainsaw Man'], 'medium', 'studios'],
        ['Name an anime character with a scar', ['Tanjiro', 'Kenshin', 'Kenpachi'], 'medium', 'characters'],
        ['Name an anime with a tournament arc', ['Dragon Ball', 'Yu Yu Hakusho', 'Hunter x Hunter'], 'medium', 'tropes'],
        ['Name an anime character who is a doctor or teacher', ['Gojo', 'Iruka', 'Tony Tony Chopper'], 'medium', 'characters'],
        ['Name an anime where food is important', ['Food Wars', 'Toriko', 'Delicious in Dungeon'], 'medium', 'genre'],
        ['Name an anime with a time loop or time travel', ['Steins;Gate', 'Re:Zero', 'Tokyo Revengers'], 'medium', 'genre'],
        ['Name an anime ending that made people cry', ['Clannad', 'Your Lie in April', 'Angel Beats'], 'medium', 'tropes'],
        ['Name an anime with a talking animal', ['Spy x Family', 'Fruits Basket', 'Cowboy Bebop'], 'medium', 'tropes'],
        ['Name a character who wears glasses', ['Ishida', 'Kaneki', 'Armin'], 'medium', 'characters'],
        ['Name an anime with a school setting', ['Haikyuu!!', 'Toradora!', 'My Hero Academia'], 'medium', 'genre'],
        ['Name a Studio Trigger or Bones anime', ['Kill la Kill', 'Fullmetal Alchemist', 'Mob Psycho 100'], 'medium', 'studios'],
        ['Name a Death Note character', ['Light', 'L', 'Ryuk'], 'medium', 'characters'],
        ['Name an anime with a famous love triangle', ['Toradora!', 'Kaguya-sama', 'Clannad'], 'medium', 'tropes'],
        ['Name an anime that has a movie', ['Demon Slayer', 'Jujutsu Kaisen 0', 'Your Name'], 'medium', 'genre'],
        ['Name an anime with a vampire', ['Hellsing', 'Vampire Knight', 'Castlevania'], 'medium', 'genre'],
        ['Name an anime from the 90s', ['Cowboy Bebop', 'Evangelion', 'Sailor Moon'], 'medium', 'classics'],
        // hard
        ['Name an anime character with no powers or magic', ['Might Guy', 'Rock Lee', 'Levi'], 'hard', 'characters'],
        ['Name a Hunter x Hunter Phantom Troupe member', ['Chrollo', 'Feitan', 'Machi'], 'hard', 'characters'],
        ['Name an anime directed by Hayao Miyazaki', ['Spirited Away', 'Castle in the Sky', 'Nausicaä'], 'hard', 'studios'],
        ['Name a Jujutsu Kaisen cursed technique', ['Limitless', 'Ten Shadows', 'Idle Transfiguration'], 'hard', 'shonen'],
        ['Name a Fullmetal Alchemist: Brotherhood homunculus', ['Envy', 'Greed', 'Pride'], 'hard', 'characters'],
        ['Name an anime composed by Yoko Kanno', ['Cowboy Bebop', 'Wolf\'s Rain', 'Ghost in the Shell: SAC'], 'hard', 'music'],
        ['Name an anime with fewer than 15 episodes', ['Erased', 'Hell\'s Paradise', 'Mob Psycho 100 III'], 'hard', 'classics'],
        ['Name a Bleach Espada', ['Grimmjow', 'Ulquiorra', 'Starrk'], 'hard', 'characters'],
        ['Name an anime where the MC is not human', ['Slime', 'Overlord', 'Spirited Away'], 'hard', 'tropes'],
        ['Name a Studio Madhouse anime', ['Death Note', 'Hunter x Hunter', 'One Punch Man'], 'hard', 'studios'],
        ['Name an anime opening by LiSA or Aimer', ['Gurenge', 'Brave Shine', 'Zankyosanka'], 'hard', 'music'],
        ['Name a Demon Slayer Hashira', ['Rengoku', 'Giyu', 'Shinobu'], 'hard', 'characters'],
        ['Name an anime with a dark or tragic ending', ['Berserk 1997', 'Devilman Crybaby', 'Evangelion'], 'hard', 'tropes'],
        ['Name a Naruto jinchuriki', ['Naruto', 'Gaara', 'Killer Bee'], 'hard', 'characters'],
        ['Name an anime with a main character over 30', ['Cowboy Bebop', 'Samurai Champloo', 'Gintama'], 'hard', 'tropes'],
        ['Name a One Piece Yonko', ['Whitebeard', 'Kaido', 'Big Mom'], 'hard', 'characters'],
        ['Name an anime where a notebook, book, or scroll is key', ['Death Note', 'Future Diary', 'Naruto'], 'hard', 'tropes'],
        ['Name an anime from before the year 2000', ['Akira', 'Evangelion', 'Lupin III'], 'hard', 'classics'],
        // genre / studio chaos
        ['Name an anime in the horror genre', ['Junji Ito Collection', 'Another', 'Higurashi'], 'medium', 'genre'],
        ['Name a romance anime', ['Toradora!', 'Your Name', 'Kaguya-sama'], 'medium', 'genre'],
        ['Name a comedy anime', ['Gintama', 'Konosuba', 'Saiki K'], 'medium', 'genre'],
        ['Name a psychological thriller anime', ['Death Note', 'Monster', 'Paranoia Agent'], 'medium', 'genre'],
        ['Name a slice of life anime', ['Barakamon', 'Non Non Biyori', 'K-On!'], 'medium', 'genre'],
        ['Name a fantasy anime', ['Frieren', 'Fairy Tail', 'Mushoku Tensei'], 'medium', 'genre'],
        ['Name a sci-fi anime', ['Steins;Gate', 'Psycho-Pass', 'Planetes'], 'medium', 'genre'],
        ['Name a Wit Studio or Kyoto Animation anime', ['Attack on Titan S1', 'K-On!', 'Violet Evergarden'], 'medium', 'studios'],
        ['Name a magical girl anime', ['Sailor Moon', 'Madoka Magica', 'Cardcaptor Sakura'], 'medium', 'genre'],
        ['Name a mystery or detective anime', ['Detective Conan', 'Monster', 'Erased'], 'medium', 'genre'],
    ];
}
