<?php

namespace Database\Seeders\Data;

/**
 * Blitz questions. Every answer is an anime title, so each row is stored as an anime_quotes row:
 * a real quote (speaker is the character) or a trivia prompt (speaker is the category label).
 * No prompt contains the answer's title.
 */
final class BlitzData
{
    public const STUDIO = 'Studio Trivia';

    public const ABILITY = 'Ability Trivia';

    public const LORE = 'Lore Trivia';

    /** @return list<array{int, string, string, string}> anime mal_id, anime title, speaker or category, prompt */
    public static function all(): array
    {
        return [...self::quotes(), ...self::studios(), ...self::abilities(), ...self::lore()];
    }

    /** @return list<array{int, string, string, string}> */
    private static function quotes(): array
    {
        return [
            [20, 'Naruto', 'Naruto Uzumaki', "I'm not gonna run away, I never go back on my word! That's my nindo: my ninja way!"],
            [21, 'One Piece', 'Nico Robin', 'I want to live! Take me with you to the sea!'],
            [21, 'One Piece', 'Edward Newgate', 'The One Piece is real!'],
            [1735, 'Naruto: Shippuuden', 'Jiraiya', 'A person grows up when they experience hardship and overcome it.'],
            [1735, 'Naruto: Shippuuden', 'Itachi Uchiha', 'Forgive me, Sasuke. This is the last time.'],
            [16498, 'Shingeki no Kyojin', 'Levi Ackerman', 'The only thing we are allowed to do is believe that we will not regret the choice we made.'],
            [16498, 'Shingeki no Kyojin', 'Armin Arlert', 'Someone who can not sacrifice anything can never change anything.'],
            [5114, 'Fullmetal Alchemist: Brotherhood', 'Edward Elric', 'Humankind cannot gain anything without first giving something in return. To obtain, something of equal value must be lost.'],
            [1, 'Cowboy Bebop', 'Closing card', "You're gonna carry that weight."],
            [1535, 'Death Note', 'Light Yagami', 'I am Justice!'],
            [1535, 'Death Note', 'Light Yagami', 'This world is rotten, and those who are making it rot deserve to die.'],
            [1575, 'Code Geass: Hangyaku no Lelouch', 'Lelouch Lamperouge', 'All hail Britannia!'],
            [9253, 'Steins;Gate', 'Rintarou Okabe', 'I am a mad scientist. It is so cool. Sooo cooool!'],
            [6, 'Trigun', 'Vash the Stampede', 'Love and peace!'],
            [849, 'Suzumiya Haruhi no Yuuutsu', 'Haruhi Suzumiya', 'If any of you are aliens, time travelers, sliders, or espers, come see me. That is all.'],
            [527, 'Pokemon', 'Ash Ketchum', 'Gotta catch them all!'],
            [2001, 'Tengen Toppa Gurren Lagann', 'Kamina', 'Who the hell do you think I am?!'],
            [40748, 'Jujutsu Kaisen', 'Satoru Gojou', "Don't worry. I'm the strongest."],
            [33352, 'Violet Evergarden', 'Violet Evergarden', 'I want to know what "I love you" means.'],
            [30, 'Neon Genesis Evangelion', 'Asuka Langley Soryu', 'Anta baka?!'],
            [16498, 'Shingeki no Kyojin', 'Eren Yeager', 'I will kill every last one of them.'],
            [20, 'Naruto', 'Naruto Uzumaki', 'Dattebayo!'],
            [813, 'Dragon Ball Z', 'Vegeta', 'I am the Prince of all Saiyans!'],
            [918, 'Gintama', 'Gintoki Sakata', 'I never learned to fight for a cause. I fight to protect what I have in front of me.'],
        ];
    }

    /** @return list<array{int, string, string, string}> */
    private static function studios(): array
    {
        $s = self::STUDIO;

        return [
            [5114, 'Fullmetal Alchemist: Brotherhood', $s, 'Studio Bones adapted this 2009 story of two brothers hunting a Philosopher\'s Stone.'],
            [40748, 'Jujutsu Kaisen', $s, 'MAPPA made this 2020 hit about a teenager who swallows a cursed finger.'],
            [44511, 'Chainsaw Man', $s, 'MAPPA adapted this 2022 devil-hunting manga about a broke teen fused with his pet devil.'],
            [16498, 'Shingeki no Kyojin', $s, "Wit Studio's 2013 breakout about humanity living behind giant walls."],
            [1535, 'Death Note', $s, "Madhouse's 2006 psychological thriller about a student and a supernatural notebook."],
            [11061, 'Hunter x Hunter (2011)', $s, "Madhouse's 2011 adaptation about a boy searching for his father, a legendary licensed adventurer."],
            [38000, 'Kimetsu no Yaiba', $s, "ufotable's 2019 adaptation about a boy carrying his demon sister."],
            [10087, 'Fate/Zero', $s, "ufotable's prequel to a Holy Grail War franchise, set during the Fourth War."],
            [33352, 'Violet Evergarden', $s, "Kyoto Animation's 2018 drama about a former soldier who writes letters for others."],
            [2167, 'Clannad', $s, "Kyoto Animation's 2007 adaptation of a visual novel about a delinquent and a girl in the drama club."],
            [849, 'Suzumiya Haruhi no Yuuutsu', $s, "Kyoto Animation's 2006 comedy about a girl who may be able to reshape reality and her SOS Brigade."],
            [1, 'Cowboy Bebop', $s, "Sunrise's 1998 space western about bounty hunters on a beat-up ship."],
            [1575, 'Code Geass: Hangyaku no Lelouch', $s, "Sunrise's 2006 mecha series about an exiled prince leading a rebellion in disguise."],
            [30, 'Neon Genesis Evangelion', $s, "Gainax's 1995 mecha classic about teenagers piloting giant biomechanical machines."],
            [2001, 'Tengen Toppa Gurren Lagann', $s, "Gainax's 2007 drill-powered mecha epic that lets you 'believe in the me that believes in you'."],
            [18679, 'Kill la Kill', $s, "Trigger's 2013 action comedy about a girl with a giant scissor blade fighting at a school ruled by living uniforms."],
            [42310, 'Cyberpunk: Edgerunners', $s, "Trigger's 2022 neon-soaked story set in a city ruled by mega-corporations."],
            [20, 'Naruto', $s, "Pierrot's 2002 adaptation about an outcast ninja who dreams of becoming his village's leader."],
            [269, 'Bleach', $s, "Pierrot's 2004 adaptation about a teenager who becomes a Soul Reaper."],
            [22319, 'Tokyo Ghoul', $s, "Pierrot's 2014 adaptation about a college student who becomes half flesh-eating predator."],
            [14719, 'JoJo no Kimyou na Bouken (TV)', $s, "David Production's 2012 adaptation of a multi-generational family saga full of dramatic poses."],
            [38671, 'Enen no Shouboutai', $s, "David Production's 2019 story about a fire brigade that fights humans turned into flaming infernals."],
            [9253, 'Steins;Gate', $s, "White Fox's 2011 time-travel thriller starring a self-declared mad scientist."],
            [31240, 'Re:Zero kara Hajimeru Isekai Seikatsu', $s, "White Fox's 2016 isekai about a shut-in who resets time by dying."],
            [9756, 'Mahou Shoujo Madoka★Magica', $s, "Shaft's 2011 deconstruction of the magical girl genre."],
            [20583, 'Haikyuu!!', $s, "Production I.G's 2014 sports story about a short volleyball player who jumps incredibly high."],
            [13601, 'Psycho-Pass', $s, "Production I.G's 2012 sci-fi thriller about a society that measures criminal tendencies."],
            [43, 'Koukaku Kidoutai', $s, "Production I.G's 1995 cyberpunk film about a cyborg major hunting a hacker called the Puppet Master."],
            [32281, 'Kimi no Na wa.', $s, "CoMix Wave Films' 2016 film about two teenagers who swap bodies across the country."],
            [38691, 'Dr. Stone', $s, "TMS Entertainment's 2019 series about a genius rebuilding civilization with science after mass petrification."],
            [199, 'Sen to Chihiro no Kamikakushi', $s, "Studio Ghibli's 2001 film about a girl who works in a bathhouse for spirits."],
            [32182, 'Mob Psycho 100', $s, "Bones' 2016 series about a middle schooler whose psychic power rises with his emotions."],
            [31964, 'Boku no Hero Academia', $s, "Bones' 2016 series about a school for aspiring superheroes in a world where most people have a Quirk."],
            [47917, 'Bocchi the Rock!', $s, "CloverWorks' 2022 comedy about a painfully shy guitarist in a band."],
            [50265, 'Spy x Family', $s, 'A 2022 co-production of Wit Studio and CloverWorks about a spy, an assassin and a telepath sharing one household.'],
            [52991, 'Sousou no Frieren', $s, "Madhouse's 2023 fantasy about an elf mage looking back after her party's adventure ends."],
            [52034, 'Oshi no Ko', $s, "Doga Kobo's 2023 series about a fan reincarnated as the child of his favorite idol."],
            [37521, 'Vinland Saga', $s, "Wit Studio's 2019 historical epic about a young Viking seeking revenge."],
            [30831, 'Kono Subarashii Sekai ni Shukufuku wo!', $s, "Studio Deen's 2016 comedy about a party of misfits in a fantasy world."],
            [11757, 'Sword Art Online', $s, "A-1 Pictures' 2012 series about players trapped in a deadly virtual MMORPG."],
            [37999, 'Kaguya-sama wa Kokurasetai: Tensai-tachi no Renai Zunousen', $s, "A-1 Pictures' 2019 comedy about two student council geniuses who refuse to confess first."],
        ];
    }

    /** @return list<array{int, string, string, string}> */
    private static function abilities(): array
    {
        $a = self::ABILITY;

        return [
            [11061, 'Hunter x Hunter (2011)', $a, 'Characters train a life-energy power system called Nen, with types like Enhancement and Conjuration.'],
            [269, 'Bleach', $a, 'Spirits wield swords called Zanpakuto, with a sealed form and a released form.'],
            [14719, 'JoJo no Kimyou na Bouken (TV)', $a, 'Psychic manifestations called Stands fight beside their users.'],
            [40748, 'Jujutsu Kaisen', $a, 'Sorcerers use cursed energy and Domain Expansions to fight curses.'],
            [20, 'Naruto', $a, 'Ninja mold chakra with hand seals to unleash jutsu.'],
            [38000, 'Kimetsu no Yaiba', $a, 'Slayers use techniques like Water and Flame styles, powered by special breathing.'],
            [31964, 'Boku no Hero Academia', $a, 'Most people are born with a special power called a Quirk.'],
            [5114, 'Fullmetal Alchemist: Brotherhood', $a, 'The golden rule of this world is equivalent exchange.'],
            [21, 'One Piece', $a, 'Eating a Devil Fruit grants a strange power but takes away the ability to swim.'],
            [1575, 'Code Geass: Hangyaku no Lelouch', $a, 'A mysterious power lets someone give a one-time absolute command to anyone who meets their eyes.'],
            [34572, 'Black Clover', $a, 'Magic Knights carry grimoires, and one boy has an anti-magic sword.'],
            [16498, 'Shingeki no Kyojin', $a, 'Some humans can transform into giants and others fight with omni-directional gear.'],
            [9253, 'Steins;Gate', $a, 'A microwave and a phone let a group send messages into the past.'],
            [31240, 'Re:Zero kara Hajimeru Isekai Seikatsu', $a, 'The protagonist returns to a checkpoint every time he dies.'],
            [37430, 'Tensei shitara Slime Datta Ken', $a, 'A man reincarnated as a slime gains a skill that analyzes and predates everything.'],
            [3588, 'Soul Eater', $a, 'Weapons that can turn into humans partner with meisters to harvest ninety-nine corrupted spirits.'],
            [22199, 'Akame ga Kill!', $a, 'Powerful relics called Imperial Arms (Teigu) are used by an assassin group.'],
            [14513, 'Magi: The Labyrinth of Magic', $a, 'Dungeons grant users Djinn Metal Vessels containing powerful spirits.'],
            [356, 'Fate/stay night', $a, 'Mages summon Heroic Spirits as Servants to fight in a deadly ritual.'],
            [13601, 'Psycho-Pass', $a, 'A Dominator weapon only fires if a person\'s Crime Coefficient is too high.'],
            [527, 'Pokemon', $a, 'Trainers catch creatures in spherical devices and battle with them.'],
            [6702, 'Fairy Tail', $a, 'Guild members use Dragon Slayer Magic and other unique styles.'],
            [23755, 'Nanatsu no Taizai', $a, 'Knights who carry Sacred Treasures belong to a group that shares a number of sins.'],
            [22319, 'Tokyo Ghoul', $a, 'Flesh-eating predators fight with organ-like weapons called Kagune.'],
            [9919, 'Ao no Exorcist', $a, 'The son of a demon lord wields blue flames and a sword called Kurikara.'],
            [1818, 'Claymore', $a, 'Half-human warriors with silver eyes fight shapeshifting monsters called Yoma.'],
            [32182, 'Mob Psycho 100', $a, 'A psychic character\'s emotions are tracked as a percentage and his power can explode.'],
            [30276, 'One Punch Man', $a, 'Heroes are ranked by an association, while its strongest member ends every fight in a single blow and is bored.'],
            [11757, 'Sword Art Online', $a, 'Players are trapped in a full-dive virtual reality headset that can kill them.'],
            [29803, 'Overlord', $a, 'A player stays logged in as his guild\'s undead leader after an MMO shuts down.'],
            [392, 'Yuu Yuu Hakusho', $a, 'A teenage ghost-turned-detective uses the Spirit Gun, fired from his finger.'],
            [813, 'Dragon Ball Z', $a, 'Warriors raise their ki and may transform into a golden-haired Super form.'],
        ];
    }

    /** @return list<array{int, string, string, string}> */
    private static function lore(): array
    {
        $l = self::LORE;

        return [
            [1, 'Cowboy Bebop', $l, 'Bounty hunters travel on a spaceship in 2071, chasing outlaws for money.'],
            [30, 'Neon Genesis Evangelion', $l, 'Teenagers pilot giant machines for an organization called NERV against beings called Angels.'],
            [1535, 'Death Note', $l, 'A top student finds a notebook dropped by a Shinigami and starts judging criminals.'],
            [777, 'Hellsing Ultimate', $l, 'An ancient vampire serves a British organization that fights the undead.'],
            [918, 'Gintama', $l, 'Aliens invade Edo and a freelance samurai runs an odd-jobs shop.'],
            [849, 'Suzumiya Haruhi no Yuuutsu', $l, 'A club leader gathers an alien, a time traveler and an esper in her SOS Brigade.'],
            [4224, 'Toradora!', $l, 'A boy with a scary face and a tiny girl nicknamed the Palmtop Tiger help each other with their crushes.'],
            [170, 'Slam Dunk', $l, 'A delinquent joins a school basketball team to impress a girl.'],
            [530, 'Bishoujo Senshi Sailor Moon', $l, 'A clumsy schoolgirl transforms to defend Earth with a team of guardians named for the planets.'],
            [6, 'Trigun', $l, 'A pacifist gunman with a huge bounty on his head wanders a desert planet.'],
            [33, 'Kenpuu Denki Berserk', $l, 'A mercenary with a massive sword joins a band led by a charismatic leader.'],
            [19, 'Monster', $l, 'A brilliant surgeon saves a boy and later hunts the killer he has become.'],
            [22535, 'Kiseijuu: Sei no Kakuritsu', $l, 'A teenager\'s right hand is taken over by an alien parasite named Migi.'],
            [34599, 'Made in Abyss', $l, 'An orphan and a robot boy descend into a giant pit full of relics and curses.'],
            [37520, 'Dororo', $l, 'A samurai\'s son born without body parts tries to take them back from demons.'],
            [164, 'Mononoke Hime', $l, 'A prince cursed by a boar god travels west and becomes entangled in a war between forest spirits and an iron town.'],
            [523, 'Tonari no Totoro', $l, 'Two sisters move to the countryside and meet a giant forest spirit.'],
            [431, 'Howl no Ugoku Shiro', $l, 'A young woman cursed by a witch moves into a wizard\'s walking castle.'],
            [47, 'Akira', $l, 'Biker gangs and a telekinetic experiment collide in a post-apocalyptic Neo-Tokyo.'],
            [37521, 'Vinland Saga', $l, 'A boy joins the mercenary band that killed his father, intending to challenge its leader.'],
            [44511, 'Chainsaw Man', $l, 'A debt-ridden teenager is recruited by a mysterious woman named Makima.'],
            [50265, 'Spy x Family', $l, 'A spy, an assassin and a telepath pretend to be one ordinary household.'],
            [52034, 'Oshi no Ko', $l, 'A doctor is reincarnated as the son of his favorite idol and enters the entertainment industry.'],
            [28223, 'Death Parade', $l, 'Two people who die at the same time are made to play deadly games at a bar between life and death.'],
            [11111, 'Another', $l, 'A transfer student discovers his class is cursed to lose one member each month.'],
            [205, 'Samurai Champloo', $l, 'A waitress hires two swordsmen to find the samurai who smells of sunflowers.'],
            [457, 'Mushishi', $l, 'A wandering healer helps people who are afflicted by primitive life forms called mushi.'],
            [52991, 'Sousou no Frieren', $l, 'A long-lived elf mage reflects on her time with the hero who defeated the Demon King.'],
            [235, 'Detective Conan', $l, 'A teenage detective shrunk into a child solves cases while hiding his identity.'],
            [8074, 'Highschool of the Dead', $l, 'Students and a teacher fight to survive a sudden outbreak of the undead.'],
        ];
    }
}
