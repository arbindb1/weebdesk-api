<?php

namespace App\Support\PassAndPlay;

use Illuminate\Support\Str;

/**
 * "We Surveyed 100 Weebs" boards. Each answer is [text, [aliases], points];
 * round boards sum to exactly 100, fast-money questions list the top 4 only.
 */
class FeudBoardBank
{
    /** @return list<array{board_id:string, question:string, category_tag:string, answers:list<array{rank:int, text:string, aliases:list<string>, points:int}>}> */
    public static function boards(): array
    {
        return self::build(self::ROUND, 'ff');
    }

    /** @return list<array{board_id:string, question:string, category_tag:string, answers:list<array{rank:int, text:string, aliases:list<string>, points:int}>}> */
    public static function fastMoney(): array
    {
        return self::build(self::FAST, 'fm');
    }

    /** @return list<string> */
    public static function categoryTags(): array
    {
        return array_values(array_unique(array_column(self::ROUND, 1)));
    }

    /** @param  list<array<mixed>>  $raw */
    private static function build(array $raw, string $prefix): array
    {
        return array_map(function (array $b) use ($prefix) {
            $answers = $b[2];
            usort($answers, fn ($x, $y) => $y[2] <=> $x[2]);

            return [
                'board_id' => $prefix.'-'.Str::slug(mb_substr($b[0], 0, 50)),
                'question' => $b[0],
                'category_tag' => $b[1],
                'answers' => array_map(fn (array $a, int $i) => [
                    'rank' => $i + 1,
                    'text' => $a[0],
                    'aliases' => $a[1],
                    'points' => $a[2],
                ], $answers, array_keys($answers)),
            ];
        }, $raw);
    }

    private const ROUND = [
        ['Top anime everyone recommends to beginners', 'recommendations', [
            ['Death Note', ['deathnote'], 24], ['Attack on Titan', ['aot', 'shingeki no kyojin'], 20],
            ['Fullmetal Alchemist: Brotherhood', ['fma', 'fmab', 'fullmetal alchemist'], 18], ['Demon Slayer', ['kimetsu no yaiba'], 12],
            ['My Hero Academia', ['mha', 'boku no hero'], 10], ['Naruto', ['naruto shippuden'], 9], ['One Punch Man', ['opm'], 7],
        ]],
        ['Most iconic anime power-ups', 'powers', [
            ['Super Saiyan', ['ssj', 'super saiyan transformation'], 30], ['Bankai', ['bleach bankai'], 18],
            ['Gear Second', ['gear 2', 'gear 5', 'gear fifth'], 14], ['Sage Mode', ['senjutsu'], 10],
            ['Ultra Instinct', ['ui', 'mastered ultra instinct'], 9], ['Titan Form', ['titan shifting'], 8],
            ['Nine-Tails Cloak', ['kurama mode', 'kyuubi cloak'], 6], ['Plus Ultra', ['one for all', 'full cowl'], 5],
        ]],
        ['Worst anime tropes people complain about', 'tropes', [
            ['Filler episodes', ['filler'], 26], ['Harem', ['harem plot'], 18], ['Power of friendship', ['friendship', 'nakama power'], 15],
            ['Plot armor', ['protagonist plot armor'], 12], ['Beach episode', ['beach arc'], 10],
            ['Overpowered MC', ['op mc', 'overpowered protagonist'], 8], ['Fan service', ['fanservice'], 6], ['Amnesia', ['amnesia arc'], 5],
        ]],
        ['Anime characters who could beat Goku', 'characters', [
            ['Saitama', ['one punch man'], 32], ['Zeno', ['zeno sama', 'omni king'], 20], ['Whis', ['whis sama'], 16],
            ['Beerus', ['lord beerus'], 12], ['Jiren', [], 8], ['Gojo Satoru', ['gojo'], 7], ['Anos Voldigoad', ['anos'], 5],
        ]],
        ['Things that happen in every shonen tournament arc', 'tropes', [
            ['Hidden power awakens', ['power up', 'awakening'], 24], ['Rival fight', ['rival match'], 20],
            ['A friend gets hurt', ['friend loses', 'someone gets injured'], 16], ['Villain crashes the tournament', ['interruption', 'surprise attack'], 14],
            ['Training montage', ['training'], 12], ['Underdog wins', ['underdog victory'], 8], ['Crowd cheers', ['audience cheering'], 6],
        ]],
        ['Most recognizable anime weapons', 'weapons', [
            ['Katana', ['sword', 'samurai sword'], 24], ['ODM Gear', ['3d maneuver gear', 'odm'], 20], ['Nichirin Blade', ['nichirin sword'], 16],
            ['Death Note', ['the notebook'], 14], ['Zanpakuto', ['zangetsu'], 12], ['Kunai', ['shuriken'], 8], ['Scythe', ['death scythe'], 6],
        ]],
        ['Name an anime studio everyone knows', 'studios', [
            ['Studio Ghibli', ['ghibli'], 26], ['MAPPA', [], 20], ['ufotable', ['ufo table'], 16], ['Kyoto Animation', ['kyoani', 'kyoto'], 12],
            ['Wit Studio', ['wit'], 10], ['Madhouse', [], 8], ['Bones', ['studio bones'], 5], ['Trigger', ['studio trigger'], 3],
        ]],
        ['Anime foods that look way better than real life', 'food', [
            ['Ramen', ['naruto ramen', 'ichiraku ramen'], 28], ['Onigiri', ['rice ball', 'rice balls'], 18], ['Giant meat', ['manga meat', 'meat on a bone'], 14],
            ['Curry rice', ['curry'], 10], ['Dango', [], 9], ['Takoyaki', [], 8], ['Bento', ['bento box'], 7], ['Strawberry shortcake', ['cake'], 6],
        ]],
        ['Name an anime opening everyone knows', 'music', [
            ['Gurenge', ['demon slayer opening'], 22], ['Guren no Yumiya', ['attack on titan opening', 'red swan'], 20],
            ['Cruel Angel\'s Thesis', ['evangelion opening', 'zankoku na tenshi no thesis'], 18], ['Blue Bird', ['naruto shippuden opening'], 12],
            ['Unravel', ['tokyo ghoul opening'], 10], ['Silhouette', ['naruto opening'], 8], ['Tank!', ['cowboy bebop opening'], 6], ['Again', ['fmab opening'], 4],
        ]],
        ['Name a famous anime villain', 'villains', [
            ['Frieza', ['freeza'], 22], ['Madara Uchiha', ['madara'], 16], ['Sukuna', ['ryomen sukuna'], 14], ['Aizen', ['sosuke aizen'], 12],
            ['Muzan Kibutsuji', ['muzan'], 11], ['Griffith', [], 9], ['Dio Brando', ['dio'], 8], ['Johan Liebert', ['johan'], 8],
        ]],
        ['Anime characters with white hair', 'characters', [
            ['Gojo Satoru', ['gojo'], 26], ['Kakashi Hatake', ['kakashi'], 22], ['Killua Zoldyck', ['killua'], 18], ['Sesshomaru', [], 10],
            ['Toshiro Hitsugaya', ['toshiro', 'hitsugaya'], 9], ['Jiraiya', [], 8], ['Ken Kaneki', ['kaneki'], 7],
        ]],
        ['Anime phrases everyone knows', 'quotes', [
            ['Nani?!', ['nani'], 24], ['Omae wa mou shindeiru', ['you are already dead'], 20], ['Plus Ultra', [], 14],
            ['Believe it!', ['dattebayo'], 12], ['Baka', ['idiot'], 12], ['Senpai notice me', ['notice me senpai'], 10], ['Yare yare daze', ['yare yare'], 8],
        ]],
        ['Anime that made weebs cry', 'emotional', [
            ['Clannad', ['clannad after story'], 22], ['Your Lie in April', ['shigatsu wa kimi no uso'], 18], ['Angel Beats', ['angel beats!'], 14],
            ['Violet Evergarden', [], 14], ['Grave of the Fireflies', ['fireflies'], 12], ['Anohana', ['anohana: the flower we saw that day'], 12], ['Fullmetal Alchemist', ['fma', 'fmab'], 8],
        ]],
        ['Ways anime protagonists get sent to another world', 'isekai', [
            ['Hit by Truck-kun', ['truck', 'truck-kun', 'hit by a truck'], 45], ['Summoned by a goddess', ['goddess', 'summoned'], 18],
            ['Overwork or falling asleep', ['sleep', 'overwork'], 12], ['Video game portal', ['game', 'vr game'], 10],
            ['Reincarnation after dying', ['reincarnated', 'die'], 8], ['Magic circle', ['summoning circle'], 7],
        ]],
        ['Best shonen protagonists', 'characters', [
            ['Monkey D. Luffy', ['luffy'], 24], ['Naruto Uzumaki', ['naruto'], 22], ['Son Goku', ['goku'], 20], ['Ichigo Kurosaki', ['ichigo'], 12],
            ['Izuku Midoriya', ['deku', 'midoriya'], 9], ['Tanjiro Kamado', ['tanjiro'], 8], ['Gon Freecss', ['gon'], 5],
        ]],
        ['Famous anime mascots and sidekicks', 'characters', [
            ['Pikachu', [], 32], ['Totoro', [], 18], ['Happy', ['happy the cat'], 12], ['Luna', ['luna the cat'], 10],
            ['Kyubey', ['kyuubey'], 9], ['Tony Tony Chopper', ['chopper'], 8], ['Meowth', [], 6], ['Jiji', ['jiji the cat'], 5],
        ]],
        ['School clubs that show up in anime', 'school', [
            ['Light music club', ['music club', 'band club'], 24], ['Volleyball club', ['volleyball'], 18], ['Literature club', ['book club'], 16],
            ['Cooking club', ['cooking'], 12], ['Swimming club', ['swim club', 'swimming'], 10], ['Occult club', ['occult research club'], 8],
            ['Tea ceremony club', ['tea club'], 7], ['Baseball club', ['baseball'], 5],
        ]],
        ['Anime protagonist hair colors', 'characters', [
            ['Black', ['black hair'], 30], ['Blonde', ['yellow', 'gold'], 22], ['Pink', ['pink hair'], 14], ['Blue', ['blue hair'], 12],
            ['White', ['silver', 'white hair'], 10], ['Red', ['red hair'], 8], ['Green', ['green hair'], 4],
        ]],
        ['Anime best girls', 'characters', [
            ['Zero Two', ['002'], 24], ['Mikasa Ackerman', ['mikasa'], 20], ['Rem', [], 18], ['Hinata Hyuga', ['hinata'], 12],
            ['Nezuko Kamado', ['nezuko'], 10], ['Makima', [], 9], ['Asuna', ['asuna yuuki'], 7],
        ]],
        ['Anime that are way too long', 'recommendations', [
            ['One Piece', [], 40], ['Naruto Shippuden', ['naruto'], 20], ['Bleach', [], 12], ['Detective Conan', ['case closed'], 10],
            ['Gintama', [], 8], ['Fairy Tail', [], 6], ['Dragon Ball', ['dragon ball z', 'dbz'], 4],
        ]],
        ['Things that happen in every hot spring episode', 'tropes', [
            ['Someone peeps', ['peeping', 'peeping tom'], 30], ['Strategic steam', ['steam covers everything', 'steam'], 22], ['Nosebleed', ['nose bleed'], 16],
            ['Bucket to the head', ['wooden bucket', 'bucket'], 12], ['Group bath', ['everyone bathes together'], 10], ['A fight breaks out', ['fight'], 6], ['Awkward silence', [], 4],
        ]],
        ['Anime deaths that broke weebs', 'emotional', [
            ['Portgas D. Ace', ['ace'], 28], ['Itachi Uchiha', ['itachi'], 22], ['L', ['l lawliet'], 14], ['Maes Hughes', ['hughes'], 12],
            ['Jiraiya', [], 10], ['Petra Ral', ['petra', 'levi squad'], 8], ['Neji Hyuga', ['neji'], 6],
        ]],
        ['Famous sports anime', 'sports', [
            ['Haikyuu!!', ['haikyuu', 'haikyu'], 30], ['Kuroko no Basket', ['kuroko\'s basketball', 'kuroko'], 18], ['Slam Dunk', [], 16],
            ['Blue Lock', [], 14], ['Hajime no Ippo', ['ippo'], 8], ['Yuri on Ice', ['yuri!!! on ice'], 8], ['Free!', ['free iwatobi swim club'], 6],
        ]],
        ['Anime with the best soundtracks', 'music', [
            ['Cowboy Bebop', ['bebop'], 26], ['Attack on Titan', ['aot'], 20], ['Demon Slayer', [], 16], ['Jujutsu Kaisen', ['jjk'], 12],
            ['Samurai Champloo', ['champloo'], 10], ['Naruto', [], 8], ['Code Geass', [], 8],
        ]],
        ['Anime girl archetypes', 'tropes', [
            ['Tsundere', [], 34], ['Yandere', [], 24], ['Kuudere', [], 14], ['Genki', ['genki girl'], 12], ['Dandere', [], 8], ['Ojou-sama', ['ojousama', 'rich girl'], 8],
        ]],
        ['Famous anime duos', 'characters', [
            ['Naruto and Sasuke', ['naruto sasuke', 'sasuke and naruto'], 28], ['Gon and Killua', ['killua and gon'], 24],
            ['Edward and Alphonse', ['ed and al', 'elric brothers'], 18], ['Luffy and Zoro', ['zoro and luffy'], 12],
            ['Natsu and Happy', ['happy and natsu'], 8], ['Light and L', ['l and light'], 6], ['Ash and Pikachu', ['pikachu and ash'], 4],
        ]],
        ['Overpowered anime protagonists', 'characters', [
            ['Saitama', ['one punch man'], 28], ['Mashle', ['mash burnedead'], 16], ['Sung Jin-Woo', ['solo leveling', 'jinwoo'], 16],
            ['Saiki Kusuo', ['saiki k', 'saiki'], 12], ['Mob', ['mob psycho', 'shigeo'], 10], ['Rimuru Tempest', ['rimuru'], 10], ['Ainz Ooal Gown', ['ainz', 'overlord'], 8],
        ]],
        ['Things found in every isekai', 'isekai', [
            ['Adventurer\'s guild', ['guild'], 26], ['Overpowered cheat skill', ['cheat skill', 'op skill'], 22], ['Harem', [], 16],
            ['Demon King', ['demon lord'], 14], ['Status screen', ['stats window', 'status window'], 12], ['Cat-ear girl', ['catgirl', 'neko girl'], 6], ['Tavern', ['inn'], 4],
        ]],
    ];

    private const FAST = [
        ['Name an anime everyone has seen', 'recommendations', [['Naruto', [], 28], ['Dragon Ball', ['dragon ball z', 'dbz'], 24], ['One Piece', [], 18], ['Death Note', [], 12]]],
        ['Name an anime food', 'food', [['Ramen', [], 38], ['Onigiri', ['rice ball'], 20], ['Dango', [], 12], ['Curry', ['curry rice'], 10]]],
        ['Name a Shonen Jump series', 'shonen', [['One Piece', [], 30], ['Naruto', [], 26], ['Dragon Ball', ['dbz'], 20], ['Bleach', [], 12]]],
        ['Name an anime character with spiky hair', 'characters', [['Goku', ['son goku'], 34], ['Deku', ['izuku'], 20], ['Ichigo', [], 14], ['Gon', [], 10]]],
        ['Name a Pokémon', 'characters', [['Pikachu', [], 40], ['Charizard', [], 18], ['Eevee', [], 12], ['Snorlax', [], 10]]],
        ['Name a famous anime ninja', 'characters', [['Naruto', [], 32], ['Kakashi', [], 24], ['Sasuke', [], 20], ['Itachi', [], 12]]],
        ['Name an anime with swords', 'weapons', [['Demon Slayer', [], 28], ['Bleach', [], 24], ['Sword Art Online', ['sao'], 20], ['Rurouni Kenshin', ['kenshin'], 12]]],
        ['Name a Studio Ghibli film', 'studios', [['Spirited Away', [], 34], ['My Neighbor Totoro', ['totoro'], 28], ['Howl\'s Moving Castle', ['howl'], 16], ['Princess Mononoke', ['mononoke'], 12]]],
        ['Name an anime anti-hero or villain protagonist', 'characters', [['Light Yagami', ['light'], 30], ['Eren Yeager', ['eren'], 20], ['Guts', [], 18], ['Lelouch', ['lelouch lamperouge'], 12]]],
        ['Name a mecha anime', 'genre', [['Gundam', [], 36], ['Evangelion', ['neon genesis evangelion'], 30], ['Code Geass', [], 14], ['Gurren Lagann', ['tengen toppa gurren lagann'], 10]]],
    ];
}
