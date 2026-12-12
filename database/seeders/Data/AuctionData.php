<?php

namespace Database\Seeders\Data;

/**
 * 50 more Squad Auction characters (the 30 in AuctionCharacterSeeder make 80). Clues are habits and
 * quirks only: never a name, anime title, signature move or weapon name.
 */
final class AuctionData
{
    /** @return list<array{string, string, string, int, int, int, int, int, int}> name, anime, clue, power, attack, speed, iq, hax, durability */
    public static function all(): array
    {
        return [
            ['Sasuke Uchiha', 'Naruto', 'Walked away from his only friend, then came back for round two', 90, 92, 93, 85, 80, 72],
            ['Madara Uchiha', 'Naruto', 'Claimed to be a ghost from the old wars and wants the whole world to sleep', 98, 97, 90, 92, 99, 90],
            ['Jiraiya', 'Naruto', 'Peeks for research, writes novels and trains one very loud student', 86, 82, 78, 80, 85, 72],
            ['Orochimaru', 'Naruto', 'Pale collector of bodies and secrets, always shopping for a new home', 84, 75, 80, 92, 92, 70],
            ['Tsunade', 'Naruto', 'Gambles terribly, drinks heavily and looks half her age', 85, 90, 70, 85, 80, 80],
            ['Rock Lee', 'Naruto', 'Green outfit, ready tears, never took a shortcut in his life', 70, 80, 90, 50, 10, 75],
            ['Gaara', 'Naruto', 'Sleepless kid with dark rings around his eyes who traded loneliness for a village', 82, 78, 72, 82, 80, 88],
            ['Sakura Haruno', 'Naruto', 'Pink-haired medic with a terrifying punch and a long road to confidence', 62, 85, 70, 85, 50, 55],
            ['Sosuke Aizen', 'Bleach', 'Smiling teacher in the front row who planned the whole story from page one', 96, 88, 85, 100, 99, 88],
            ['Ichigo Kurosaki', 'Bleach', 'Orange-haired teen who just wants to protect his family and accidentally inherited a job', 90, 92, 90, 65, 80, 85],
            ['Byakuya Kuchiki', 'Bleach', 'Aristocrat whose scarf costs more than your house and who is very strict about rules', 85, 85, 88, 85, 70, 75],
            ['Toshiro Hitsugaya', 'Bleach', 'Youngest in his rank, hates being called small, loves melon', 80, 80, 85, 90, 75, 62],
            ['Hisoka Morow', 'Hunter x Hunter', 'Playing-card jester who cannot resist ripe prospects', 82, 85, 85, 88, 85, 75],
            ['Kurapika', 'Hunter x Hunter', 'Vengeful scholar whose eyes glow red whenever he is furious', 76, 72, 80, 92, 90, 50],
            ['Meruem', 'Hunter x Hunter', 'Born at the top of a swarm, learned patience from a blind game player', 97, 98, 95, 99, 85, 92],
            ['Isaac Netero', 'Hunter x Hunter', 'Elderly chairman who prays a lot and hits harder than anyone half his age', 90, 90, 85, 85, 92, 70],
            ['Edward Newgate', 'One Piece', 'The strongest old man at sea, calls everyone aboard his children', 94, 96, 70, 78, 80, 95],
            ['Sanji', 'One Piece', 'Chef who never raises a hand to a lady and smokes while cooking', 82, 85, 90, 70, 55, 72],
            ['Nico Robin', 'One Piece', 'Calm scholar who smiles at morbid jokes and reads old stones', 78, 60, 70, 92, 85, 55],
            ['Portgas D. Ace', 'One Piece', 'Freckled second-in-line with a famous crew and a soft spot for his kid brother', 85, 88, 85, 70, 75, 70],
            ['Dracule Mihawk', 'One Piece', 'Bored swordsman living in a ruined castle who picks his duels carefully', 92, 96, 88, 85, 55, 82],
            ['Son Gohan', 'Dragon Ball', 'Studious kid who becomes terrifying when his friends are hurt', 90, 88, 85, 85, 60, 85],
            ['Frieza', 'Dragon Ball', 'Polite tyrant who sells planets and always has one more form', 95, 94, 94, 88, 80, 90],
            ['Piccolo', 'Dragon Ball', 'Green-skinned guardian who trains in weighted clothes and regrows lost limbs', 84, 80, 82, 85, 70, 80],
            ['Jotaro Kujo', 'JoJo no Kimyou na Bouken', 'Stoic teen in a long coat who gets angry when you litter or lie', 86, 85, 85, 85, 85, 80],
            ['Dio Brando', 'JoJo no Kimyou na Bouken', 'Charismatic night owl who loves dramatic poses and stealing bodies', 92, 90, 88, 92, 95, 92],
            ['Giorno Giovanna', 'JoJo no Kimyou na Bouken', 'Gang-star with a dream who brings everything he touches to life', 84, 70, 75, 88, 92, 72],
            ['Yuji Itadori', 'Jujutsu Kaisen', 'Joined the occult club for fun and swallowed something he should not have', 82, 88, 85, 55, 55, 90],
            ['Megumi Fushiguro', 'Jujutsu Kaisen', 'Moody teen who makes animal shapes with his hands', 74, 70, 75, 88, 80, 65],
            ['Nobara Kugisaki', 'Jujutsu Kaisen', 'Country girl who loves the city and hates being underestimated', 70, 72, 72, 75, 65, 60],
            ['Toji Fushiguro', 'Jujutsu Kaisen', 'Gambler with no magic at all and an unforgivably bad reputation as a father', 90, 95, 96, 80, 60, 90],
            ['Kento Nanami', 'Jujutsu Kaisen', 'Former salaryman who hates overtime and wears a tie to fights', 78, 78, 75, 88, 80, 72],
            ['Makima', 'Chainsaw Man', 'Calm supervisor whose orders you cannot refuse', 90, 70, 70, 95, 99, 90],
            ['Denji', 'Chainsaw Man', 'Poor teenager whose big dream is a normal life with jam on his toast', 65, 75, 72, 30, 50, 92],
            ['Power', 'Chainsaw Man', 'Fib-prone fiend who hates baths and loves her cat', 66, 74, 78, 20, 70, 70],
            ['Izuku Midoriya', 'My Hero Academia', 'Note-taking superfan who breaks a limb with every punch', 78, 82, 80, 90, 70, 60],
            ['Katsuki Bakugo', 'My Hero Academia', 'Hot-tempered rival with sweaty hands and a loud voice', 80, 85, 85, 82, 70, 70],
            ['Shoto Todoroki', 'My Hero Academia', 'Two-toned student who shed his father\'s expectations', 82, 85, 82, 85, 78, 72],
            ['Reigen Arataka', 'Mob Psycho 100', 'Self-proclaimed spirit master who sells salt and big talk', 40, 15, 50, 90, 20, 40],
            ['Tatsumaki', 'One-Punch Man', 'Tiny, rude, and floats while sitting down', 94, 92, 90, 85, 98, 70],
            ['Genos', 'One-Punch Man', 'Cyborg who takes notes on his teacher and wants to upgrade', 78, 88, 90, 70, 60, 75],
            ['Roy Mustang', 'Fullmetal Alchemist: Brotherhood', 'Colonel who wants to rise to the top and snaps his gloved fingers when he is annoyed', 80, 85, 70, 92, 90, 60],
            ['Alphonse Elric', 'Fullmetal Alchemist: Brotherhood', 'Hollow-armored kid who adopts every stray cat he sees', 68, 70, 60, 85, 80, 90],
            ['Senku Ishigami', 'Dr. Stone', 'Spiky-haired teen who is ten billion percent sure of every plan', 60, 20, 45, 100, 95, 40],
            ['Natsu Dragneel', 'Fairy Tail', 'Pink-haired brawler who gets motion sick and travels with a flying blue cat', 82, 90, 85, 45, 80, 85],
            ['Meliodas', 'The Seven Deadly Sins', 'Bartender with a talking pig and bad boundaries', 88, 92, 90, 82, 85, 88],
            ['Asta', 'Black Clover', 'Magicless kid who yells promises and swings oversized black swords', 74, 85, 80, 40, 70, 90],
            ['Kirito', 'Sword Art Online', 'Solo gamer dressed in black with two swords and too many admirers', 76, 80, 90, 75, 60, 60],
            ['Griffith', 'Berserk', 'Beautiful commander who once had a dream bigger than himself', 90, 85, 80, 98, 92, 70],
            ['Escanor', 'The Seven Deadly Sins', 'Timid by night, unbearable by day, and he praises the sun', 96, 98, 70, 70, 98, 90],
        ];
    }
}
