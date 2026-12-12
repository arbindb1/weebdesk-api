<?php

namespace Database\Seeders\Data;

/** 100 Would You Rather dilemmas, 20 per category. */
final class WyrData
{
    public const CATEGORIES = ['POWER TRADE', 'VILLAIN ARC', 'CURSED FATE', 'ISEKAI RULE', 'HOT TAKE'];

    /** @return list<array{string, string, string}> category, option A, option B */
    public static function all(): array
    {
        return [
            // POWER TRADE: pick one ability and live with its price.
            ['POWER TRADE', 'Have Gojo\'s Limitless but sleep only 2 hours a night', 'Have Saitama\'s strength but lose all feeling of excitement'],
            ['POWER TRADE', 'Wield Zoro\'s three-sword style with no sense of direction', 'Wield Luffy\'s rubber body and never swim again'],
            ['POWER TRADE', 'Own the Sharingan but go blind slowly', 'Own the Byakugan but be clan-branded forever'],
            ['POWER TRADE', 'Get Light\'s Death Note with its 23-day limit', 'Get L\'s mind with a sugar-only diet'],
            ['POWER TRADE', 'Have Killua\'s lightning speed with no stamina', 'Have Gon\'s Jajanken with one use per week'],
            ['POWER TRADE', 'Have Edward\'s alchemy but give up one limb', 'Have Mustang\'s flame alchemy but be unable to cook'],
            ['POWER TRADE', 'Be able to freeze time like Dio but only for 1 second', 'Be able to rewind time like Subaru but only by dying'],
            ['POWER TRADE', 'Control all four elements as the Avatar', 'Control Kurama as a Jinchuriki'],
            ['POWER TRADE', 'Have Midoriya\'s One For All but break a bone each use', 'Have Bakugo\'s Explosion with permanent sweaty palms'],
            ['POWER TRADE', 'Wield a Zanpakuto that is loud and unreliable', 'Summon a Stand that is quiet and fragile'],
            ['POWER TRADE', 'Have Rimuru\'s Great Sage skill and no friends', 'Have Ainz\'s army and no social skills'],
            ['POWER TRADE', 'Master Water Breathing but only against demons', 'Master Flame Breathing but only at night'],
            ['POWER TRADE', 'Have Levi\'s agility but ODM gas that runs out fast', 'Have Mikasa\'s strength but no 3D gear'],
            ['POWER TRADE', 'Possess Meliodas\'s Full Counter', 'Possess Escanor\'s Sun power at noon only'],
            ['POWER TRADE', 'Use Kurapika\'s chains with a deadly vow', 'Use Hisoka\'s Bungee Gum with a personality to match'],
            ['POWER TRADE', 'Have Gohan\'s hidden power only when furious', 'Have Vegeta\'s pride-powered growth only when losing'],
            ['POWER TRADE', 'Have Kakashi\'s copy ability but only once per day', 'Have Itachi\'s Mangekyo but constant migraines'],
            ['POWER TRADE', 'Be a Pokemon Master with only a Magikarp', 'Be a Digimon Tamer with a partner who evolves rarely'],
            ['POWER TRADE', 'Be a Hunter with a Nen ability that is useless in combat', 'Be a Soul Reaper with a Zanpakuto that has a terrible personality'],
            ['POWER TRADE', 'Win every fight but never get a rematch', 'Lose every fight but always get one more try'],

            // VILLAIN ARC: moral lines, villains and who you'd side with.
            ['VILLAIN ARC', 'Join Aizen\'s plan for a better Soul Society', 'Join Lelouch\'s plan to reshape the world'],
            ['VILLAIN ARC', 'Team up with Johan Liebert for one day', 'Team up with Light Yagami for one day'],
            ['VILLAIN ARC', 'Be hunted by Hisoka', 'Be adopted by Dio Brando'],
            ['VILLAIN ARC', 'Fight Frieza at full power with a team', 'Fight Meruem alone with one lucky trick'],
            ['VILLAIN ARC', 'Argue with Madara and lose', 'Argue with Sukuna and lose'],
            ['VILLAIN ARC', 'Be the sidekick of a polite villain', 'Be the rival of a loud villain'],
            ['VILLAIN ARC', 'Work for Muzan with a good salary and bad health plan', 'Work for Shigaraki with no salary and a good cause'],
            ['VILLAIN ARC', 'Have Makima as your boss', 'Have Aizen as your mentor'],
            ['VILLAIN ARC', 'Defeat a villain by forgiving them', 'Defeat a villain by outsmarting them'],
            ['VILLAIN ARC', 'Turn evil and earn a redemption arc', 'Stay good and be betrayed by your best friend'],
            ['VILLAIN ARC', 'Fall for a yandere who loves you too much', 'Be loved by a villain who respects you too much'],
            ['VILLAIN ARC', 'Replace Light as Kira', 'Replace Lelouch as Zero'],
            ['VILLAIN ARC', 'Be a villain with a tragic backstory nobody cares about', 'Be a hero with a perfect past nobody believes'],
            ['VILLAIN ARC', 'Fight the Akatsuki as a rookie', 'Fight the Phantom Troupe as a rookie'],
            ['VILLAIN ARC', 'Get a redemption arc and die in it', 'Get no redemption and live forever'],
            ['VILLAIN ARC', 'Have your villain monologue interrupted every time', 'Have your hero speech interrupted every time'],
            ['VILLAIN ARC', 'Be the final boss of a shounen who is always one phase short', 'Be the mid-boss of a seinen who always gets the better ending'],
            ['VILLAIN ARC', 'Trust Gin Ichimaru', 'Trust Gendo Ikari'],
            ['VILLAIN ARC', 'Have the freedom of a villain who answers to no one', 'Have the discipline of a hero who answers to everyone'],
            ['VILLAIN ARC', 'Be the person who ends a war at a terrible price', 'Be the person who prevents a war and is called a coward'],

            // CURSED FATE: dark twists and unlucky destinies.
            ['CURSED FATE', 'Be Eren with an unstoppable destiny', 'Be Subaru with an unstoppable timeline'],
            ['CURSED FATE', 'Die and return to a checkpoint like Subaru', 'Never die, but watch everyone you love age and leave'],
            ['CURSED FATE', 'Bear the mark of a cursed seal', 'Bear the brand of sacrifice like Guts'],
            ['CURSED FATE', 'Be the last survivor of your clan', 'Be the only one who remembers a world that no longer exists'],
            ['CURSED FATE', 'Hold a curse that kills you in 20 years but makes you unstoppable', 'Hold a blessing that lets you live forever but makes you powerless'],
            ['CURSED FATE', 'Be Kaneki in the torture chair', 'Be Guts at the Eclipse'],
            ['CURSED FATE', 'Know the exact day you will die', 'Know exactly who will betray you'],
            ['CURSED FATE', 'Be a Titan Shifter with 13 years to live', 'Be a Jinchuriki with a village that fears you'],
            ['CURSED FATE', 'Live through one episode that ruins everything', 'Live through a 24-episode slow burn that ruins everything'],
            ['CURSED FATE', 'Be a main character who always loses a loved one', 'Be a side character who always survives'],
            ['CURSED FATE', 'Be cursed to repeat one day forever', 'Be cursed to forget every day'],
            ['CURSED FATE', 'Make a contract with Kyubey', 'Make a contract with a demon lord'],
            ['CURSED FATE', 'Lose your closest friend to a villain', 'Lose your mentor to your own mistake'],
            ['CURSED FATE', 'Fight your best friend at the finale', 'Fight your sibling at the finale'],
            ['CURSED FATE', 'Be reborn without any memories of your past life', 'Be reborn with every memory of your past life'],
            ['CURSED FATE', 'Be the hero of a story that ends bittersweet', 'Be the villain of a story that ends happy'],
            ['CURSED FATE', 'Be a ghoul who can never eat what you love', 'Be a vampire who can never see the sun'],
            ['CURSED FATE', 'Go through the Hunter Exam with only one try', 'Go through the Chunin Exams with only one teammate'],
            ['CURSED FATE', 'Meet the god of death and be asked to trade', 'Meet the god of luck and be asked to bet'],
            ['CURSED FATE', 'Survive a battle royale with strangers', 'Survive a game of survival with friends'],

            // ISEKAI RULE: dropped into another world.
            ['ISEKAI RULE', 'Be reincarnated as a slime with infinite potential', 'Be reincarnated as a villainess with a bad ending flag'],
            ['ISEKAI RULE', 'Be isekai\'d with a cheat skill and no map', 'Be isekai\'d with a map and no skill'],
            ['ISEKAI RULE', 'Be summoned as the Hero and have to save the world', 'Be summoned as the Demon Lord and have to rule it'],
            ['ISEKAI RULE', 'Wake up in a VR game like SAO with no logout', 'Wake up in a magic school with no way home'],
            ['ISEKAI RULE', 'Isekai with a goddess who is useless', 'Isekai with a companion who is overpowered but annoying'],
            ['ISEKAI RULE', 'Live in the world of Konosuba', 'Live in the world of Overlord'],
            ['ISEKAI RULE', 'Be a farmer with unlimited power', 'Be a king with limited power'],
            ['ISEKAI RULE', 'Be reborn as a Demon King\'s child', 'Be reborn as a Hero\'s younger sibling'],
            ['ISEKAI RULE', 'Be the strongest character in a world with no one to fight', 'Be average in a world full of monsters'],
            ['ISEKAI RULE', 'Isekai into the world of Re:Zero', 'Isekai into the world of Mushoku Tensei'],
            ['ISEKAI RULE', 'Gain a harem and a debt', 'Gain a guild and a rival'],
            ['ISEKAI RULE', 'Be trapped in a fantasy world with a time limit', 'Be trapped in a fantasy world with unlimited time but no purpose'],
            ['ISEKAI RULE', 'Get one wish granted by the goddess at the start', 'Get one wish granted at the end of your journey'],
            ['ISEKAI RULE', 'Be a tamer with a legendary beast that sleeps all day', 'Be a mage with a legendary staff that talks too much'],
            ['ISEKAI RULE', 'Swap places with your favorite protagonist', 'Swap places with their rival'],
            ['ISEKAI RULE', 'Own a shop in an isekai tavern', 'Be a wandering adventurer in the same world'],
            ['ISEKAI RULE', 'Reincarnate as a spider', 'Reincarnate as a vending machine'],
            ['ISEKAI RULE', 'Be teleported with your whole class', 'Be teleported alone'],
            ['ISEKAI RULE', 'Learn magic by reading a thousand books', 'Learn magic by failing a thousand times'],
            ['ISEKAI RULE', 'Return home after ten years of adventure', 'Stay forever and never see home again'],

            // HOT TAKE: the arguments fans can't stop having.
            ['HOT TAKE', 'Sub forever', 'Dub forever'],
            ['HOT TAKE', 'Fillers are worth it', 'Skip all fillers forever'],
            ['HOT TAKE', 'The manga is always better than the anime', 'The anime is better than the manga when it is done right'],
            ['HOT TAKE', 'Naruto has the best story of the Big 3', 'One Piece has the best story of the Big 3'],
            ['HOT TAKE', 'Gojo should have stayed alive', 'Gojo\'s fate was the right call'],
            ['HOT TAKE', 'Studio Ghibli is the peak of animation', 'Studio MAPPA is the peak of modern animation'],
            ['HOT TAKE', 'Netflix anime adaptations are fine', 'Netflix anime adaptations should never be made'],
            ['HOT TAKE', 'Sakura is the worst female lead', 'Sakura is misunderstood'],
            ['HOT TAKE', 'Death Note\'s second half is a letdown', 'Death Note is perfect to the end'],
            ['HOT TAKE', 'Attack on Titan\'s ending was bad', 'Attack on Titan\'s ending was perfect'],
            ['HOT TAKE', 'Dragon Ball Super ruined Dragon Ball', 'Dragon Ball Super saved Dragon Ball'],
            ['HOT TAKE', 'Rewatching a favorite is better than a new anime', 'A new anime is always better than rewatching'],
            ['HOT TAKE', 'A 12-episode anime is the perfect length', 'A 100-episode anime is the perfect length'],
            ['HOT TAKE', 'Opening skips are a crime', 'Opening skips are a necessity'],
            ['HOT TAKE', 'Anime openings matter more than the show', 'The show matters more than the opening'],
            ['HOT TAKE', 'The power of friendship is the best shounen trope', 'The power of friendship is the most overused shounen trope'],
            ['HOT TAKE', 'Waifu wars are the best part of fandom', 'Waifu wars are the worst part of fandom'],
            ['HOT TAKE', 'Anime movies are better than the series', 'Anime series are better than the movies'],
            ['HOT TAKE', 'Slice of life is the best genre', 'Shounen battle is the best genre'],
            ['HOT TAKE', 'The ending always matters more than the journey', 'The journey always matters more than the ending'],
        ];
    }
}
