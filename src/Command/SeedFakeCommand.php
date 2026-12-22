<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Analysis;
use App\Entity\Candidate;
use App\Entity\Challenge;
use App\Entity\ChallengeEntry;
use App\Entity\CoachPlan;
use App\Entity\Comment;
use App\Entity\Conversation;
use App\Entity\Critique;
use App\Entity\CritiqueRequest;
use App\Entity\Event;
use App\Entity\Exercise;
use App\Entity\ExtraPost;
use App\Entity\Follow;
use App\Entity\FriendRequest;
use App\Entity\LicenseRequest;
use App\Entity\LightEntry;
use App\Entity\Message;
use App\Entity\Notification;
use App\Entity\Payment;
use App\Entity\Photo;
use App\Entity\PhotoCategory;
use App\Entity\Reaction;
use App\Entity\Report;
use App\Entity\SavedPhoto;
use App\Entity\Series;
use App\Entity\Spotlight;
use App\Entity\SupportMessage;
use App\Entity\SupportTicket;
use App\Entity\User;
use App\Entity\Vote;
use App\Entity\WaitlistEntry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Popola il database con dati demo: utenti, foto (immagini reali generate da
 * scripts/seed-images.mjs del progetto Node) e il set completo di contenuti
 * social, sfide, critiche, messaggi, moderazione, pagamenti e supporto.
 *
 * Uso: php bin/console app:seed-fake
 * Prima va lanciato il generatore immagini (node scripts/seed-images.mjs).
 */
#[AsCommand(name: 'app:seed-fake', description: 'Genera utenti, foto e contenuti demo')]
final class SeedFakeCommand extends Command
{
    /** Password di tutti gli account demo. */
    private const PASSWORD = 'fotoshare123';

    private const GENRES = ['landscape', 'street', 'people', 'architecture', 'nature', 'night', 'black-and-white', 'travel'];
    private const LEVELS = ['principiante', 'amatoriale', 'avanzato'];
    private const LICENSES = ['ARR', 'ARR', 'ARR', 'CC_BY', 'CC_BY_SA', 'CC_BY_NC', 'CC0'];
    private const REACTIONS = ['love', 'fire', 'light', 'compo', 'wow'];

    private const ADJ = ['First', 'Quiet', 'Golden', 'Silent', 'Deep', 'Cold', 'Warm', 'Hidden', 'Broken', 'Soft', 'Distant', 'Late'];
    private const NOUNS = [
        'landscape' => ['Light', 'Ridge', 'Valley', 'Shore', 'Peak', 'Horizon'],
        'street' => ['Crossing', 'Alley', 'Corner', 'Rush', 'Shadows', 'Facade'],
        'people' => ['Window Light', 'Portrait', 'Gaze', 'Hands', 'Backlight', 'Moment'],
        'architecture' => ['Colonnade', 'Lines', 'Concrete', 'Stairs', 'Atrium', 'Grid'],
        'nature' => ['Petals', 'Dew', 'Forest', 'Bloom', 'Moss', 'Canopy'],
        'night' => ['Stars', 'Milky Way', 'Blue Hour', 'Moon', 'Long Exposure', 'City Lights'],
        'black-and-white' => ['Diagonals', 'Contrast', 'Stairs', 'Tones', 'Silhouette', 'Grain'],
        'travel' => ['Old Town', 'Bell Tower', 'Harbour', 'Roads', 'Passage', 'Rooftops'],
    ];

    private const CAPTIONS = [
        'Available light, no flash. Feedback welcome.',
        'Handheld, wide open. I waited for the right moment.',
        'Tripod and a long exposure, just after sunset.',
        'Trying a closer crop this time.',
        'Straight out of camera, minor contrast only.',
        'The light did all the work here.',
        'Still learning this genre, open to critique.',
        'Second attempt at this location.',
    ];

    private const PLACES = [
        [47.26971, 9.39958, true, 'Seealpsee, Appenzell'],
        [45.46, 9.19, false, 'Milano'],
        [51.5074, -0.1278, false, 'London'],
        [46.55745, 7.98431, true, 'Berner Oberland'],
        [45.76223, 4.82702, true, 'Vieux Lyon'],
        [42.96, 12.39, false, 'Umbria'],
        [51.90933, 4.48683, true, 'Rotterdam'],
        [48.8566, 2.3522, false, 'Paris'],
        [41.3851, 2.1734, false, 'Barcelona'],
        [52.52, 13.405, false, 'Berlin'],
    ];

    /** Traduzioni delle sfide (9 lingue) come nel seed Node. */
    private const CHALLENGES = [
        'la-magia-della-luce' => [
            'de' => ['Magie des Lichts', 'Fotografiere nur mit natürlichem Licht.', 'Ein Bild, in dem natürliches Licht die Hauptrolle spielt.'],
            'en' => ['The magic of light', 'Shoot using natural light only.', 'An image where natural light is the real protagonist.'],
            'fr' => ['La magie de la lumière', 'Photographie uniquement à la lumière naturelle.', 'Une image où la lumière naturelle est la vraie protagoniste.'],
            'es' => ['La magia de la luz', 'Fotografía solo con luz natural.', 'Una imagen en la que la luz natural sea la verdadera protagonista.'],
            'it' => ['La magia della luce', 'Fotografa usando solo la luce naturale.', "Un'immagine in cui la luce naturale sia la vera protagonista."],
            'nl' => ['De magie van licht', 'Fotografeer alleen met natuurlijk licht.', 'Een beeld waarin natuurlijk licht de hoofdrol speelt.'],
            'pl' => ['Magia światła', 'Fotografuj tylko w naturalnym świetle.', 'Zdjęcie, w którym naturalne światło gra główną rolę.'],
            'pt' => ['A magia da luz', 'Fotografa apenas com luz natural.', 'Uma imagem em que a luz natural é a verdadeira protagonista.'],
            'ar' => ['سحر الضوء', 'صوّر بالضوء الطبيعي فقط.', 'صورة يكون فيها الضوء الطبيعي البطل الحقيقي.'],
        ],
        'minimalismo-urbano' => [
            'de' => ['Urbaner Minimalismus', 'Weniger Elemente, mehr Bedeutung.', 'Ein Stadtfoto mit höchstens drei Elementen und viel Negativraum.'],
            'en' => ['Urban minimalism', 'Fewer elements, more meaning.', 'A city shot with at most three elements and plenty of negative space.'],
            'fr' => ['Minimalisme urbain', "Moins d'éléments, plus de sens.", 'Une photo urbaine avec au plus trois éléments et beaucoup espace négatif.'],
            'es' => ['Minimalismo urbano', 'Menos elementos, más significado.', 'Una foto urbana con como máximo tres elementos y mucho espacio negativo.'],
            'it' => ['Minimalismo urbano', 'Meno elementi, più significato.', 'Uno scatto in città con al massimo tre elementi e molto spazio negativo.'],
            'nl' => ['Urban minimalisme', 'Minder elementen, meer betekenis.', 'Een stadsfoto met hooguit drie elementen en veel negatieve ruimte.'],
            'pl' => ['Miejski minimalizm', 'Mniej elementów, więcej znaczenia.', 'Zdjęcie miejskie z najwyżej trzema elementami.'],
            'pt' => ['Minimalismo urbano', 'Menos elementos, mais significado.', 'Uma foto urbana com no máximo três elementos e muito espaço negativo.'],
            'ar' => ['البساطة الحضرية', 'عناصر أقل، معنى أكثر.', 'لقطة في المدينة بثلاثة عناصر على الأكثر ومساحة فارغة كبيرة.'],
        ],
        'riflessi' => [
            'de' => ['Spiegelungen', 'Pfützen, Schaufenster, Wasser: die Welt doppelt.', 'Nutze eine Spiegelung als zentrales Element der Komposition.'],
            'en' => ['Reflections', 'Puddles, shop windows, water: the world doubled.', 'Use a reflection as the central element of the composition.'],
            'fr' => ['Reflets', 'Flaques, vitrines, eau : le monde en double.', 'Utilise un reflet comme élément central de la composition.'],
            'es' => ['Reflejos', 'Charcos, escaparates, agua: el mundo duplicado.', 'Usa un reflejo como elemento central de la composición.'],
            'it' => ['Riflessi', 'Pozzanghere, vetrine, acqua: il mondo raddoppiato.', 'Usa un riflesso come elemento centrale della composizione.'],
            'nl' => ['Reflecties', 'Plassen, etalages, water: de wereld dubbel.', 'Gebruik een reflectie als centraal element van de compositie.'],
            'pl' => ['Odbicia', 'Kałuże, witryny, woda: świat podwojony.', 'Użyj odbicia jako centralnego elementu kompozycji.'],
            'pt' => ['Reflexos', 'Poças, montras, água: o mundo a dobrar.', 'Usa um reflexo como elemento central da composição.'],
            'ar' => ['الانعكاسات', 'برك وواجهات محلات وماء: العالم مضاعفًا.', 'استخدم انعكاسًا عنصرًا مركزيًا في التكوين.'],
        ],
    ];

    /** @var string[] */
    private const COMMENT_BODIES = [
        'Che gestione delle alte luci! Il cielo ha tutta la gamma tonale.',
        'The foreground really pulls me into the frame. Which focal length?',
        'Starkes Timing mit den Schatten. Ich würde rechts etwas enger schneiden.',
        'La luce sul soggetto è morbidissima, bellissimo il catchlight.',
        'Die Wiederholung der Linien ist hypnotisch. Ein Mensch als Größenvergleich wäre spannend.',
        'Great for a first try! Maybe a bit less noise reduction to keep the detail crisp.',
        'La diagonale conduce lo sguardo perfettamente.',
        '¡Qué ambiente! La luz al fondo es preciosa.',
        'Les lignes sont parfaites, bravo pour la netteté.',
        'Sehr schön reduziert. Weniger wäre hier tatsächlich mehr.',
        'Love the palette — very consistent grading throughout.',
        'Hätte den Horizont vielleicht einen Hauch gerader ausgerichtet.',
    ];

    private const CRITIQUES = [
        'Composition works: the subject sits on a third and the leading line carries the eye. Midtones are clean and the shadow detail holds. The edges are where it gets busy.',
        'Try to simplify what enters the frame: step one pace to the side and let the right edge go empty. The light is nice but flat; a side light would add volume.',
        'Strong series potential. Next step: keep the horizon level in-camera and shoot into the golden hour for warmth.',
    ];

    private EntityManagerInterface $em;

    public function __construct(
        EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
        parent::__construct();
        $this->em = $em;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        mt_srand(20260101);

        $manifestPath = $this->projectDir.'/var/seed/images.json';
        if (!is_file($manifestPath)) {
            $io->error(sprintf('Manifest immagini mancante: %s. Esegui prima "node scripts/seed-images.mjs" dal progetto Node.', $manifestPath));

            return Command::FAILURE;
        }
        /** @var array{photos: list<array{key: string, genre: string, width: int, height: int}>, avatars: list<string>} $manifest */
        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, \JSON_THROW_ON_ERROR);

        $images = $manifest['photos'];
        $avatars = $manifest['avatars'];

        $io->title('Seed dati demo');
        $this->purge($io);

        $ago = static fn (float $days): \DateTimeImmutable => new \DateTimeImmutable(sprintf('-%d seconds', (int) ($days * 86400)));
        $pick = static fn (array $a) => $a[mt_rand(0, \count($a) - 1)];
        $ymd = static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d');

        // ---------------------------------------------------------------- utenti
        $hash = $this->hasher->hashPassword($this->newUser('tmp', 'tmp', '', ''), self::PASSWORD);

        $makeUser = function (string $name, string $username, string $email, string $locale, array $extra = []) use ($hash): User {
            $u = $this->newUser($name, $username, $email, $locale);
            $u->setPassword($hash);
            $u->setCreatedAt($extra['createdAt'] ?? new \DateTimeImmutable());
            if (isset($extra['genres'])) {
                $u->setGenres($extra['genres']);
            }
            if (isset($extra['level'])) {
                $u->setLevel($extra['level']);
            }
            if (isset($extra['bio'])) {
                $u->setBio($extra['bio']);
            }
            if (isset($extra['role'])) {
                $u->setRole($extra['role']);
            }
            if (isset($extra['plan'])) {
                $u->setPlan($extra['plan']);
            }
            if (isset($extra['karma'])) {
                $u->setKarma($extra['karma']);
            }
            if (isset($extra['critiqueCredits'])) {
                $u->setCritiqueCredits($extra['critiqueCredits']);
            }
            if (isset($extra['avatarKey'])) {
                $u->setAvatarKey($extra['avatarKey']);
            }
            $this->em->persist($u);

            return $u;
        };

        $avatarPool = $avatars === [] ? null : $avatars;

        $admin = $makeUser('Admin Fotoshare', 'admin', 'admin@fotoshare.app', 'de', [
            'role' => 'ADMIN', 'plan' => 'PRO', 'createdAt' => $ago(180),
            'bio' => 'Account amministratore della piattaforma.',
        ]);
        $admin->setProInterval('month');
        $admin->setProRenewsAt($ago(-30));
        $admin->setAvatarKey(array_shift($avatarPool));

        $demo = $makeUser('Alex Demo', 'alex.demo', 'demo@fotoshare.app', 'de', [
            'genres' => 'landscape,street', 'bio' => 'Fotografo per hobby, voglio migliorare. Account demo.',
            'critiqueCredits' => 3, 'createdAt' => $ago(45),
        ]);
        $demo->setAvatarKey(array_shift($avatarPool));

        $authors = [
            ['Lena Hofmann', 'lena.hfm', 'landscape,night', 'avanzato', 'de', 'Berge, Nebel und lange Belichtungen. Meistens in den Alpen unterwegs.'],
            ['Giulia Ferri', 'giulia.street', 'street,black-and-white', 'amatoriale', 'it', 'Storie di città, a piedi e con una 35mm.'],
            ['Noah Becker', 'noah.frames', 'people,street', 'amatoriale', 'de', 'Porträts mit Fensterlicht. Berlin.'],
            ['Maya Okafor', 'maya.okf', 'architecture,travel', 'principiante', 'en', 'Lines, symmetry and slow travel. London based.'],
            ['Elena Russo', 'elena.macro', 'nature', 'avanzato', 'it', 'Il mondo piccolo, da vicino.'],
            ['Jonas Meier', 'jonas.mr', 'night,landscape', 'amatoriale', 'de', 'Nachtfotografie aus Zürich.'],
            ['Camille Laurent', 'camille.lx', 'street,travel', 'amatoriale', 'fr', 'Lyon, la lumière du matin et les ruelles.'],
            ['Lucía Ortega', 'lucia.ort', 'people,nature', 'principiante', 'es', 'Retratos con luz natural desde Valencia.'],
            ['Daan de Vries', 'daan.dv', 'architecture,black-and-white', 'avanzato', 'nl', 'Lijnen en schaduwen in Rotterdam.'],
        ];
        $extraAuthors = [
            ['Marco Bianchi', 'marco.b', 'street,reportage', 'amatoriale', 'it', 'Roma, racconto per strada.'],
            ['Anouk Visser', 'anouk.v', 'nature,still-life', 'principiante', 'nl', 'Bloemen en stillevens in natuurlijk licht.'],
            ['Tomas Novak', 'tomas.nk', 'technique', 'avanzato', 'pl', 'Sport e movimento, tempi rapidi.'],
            ['Sarah Klein', 'sarah.kl', 'people,nude', 'amatoriale', 'de', 'Porträts und Körperstudien mit Available Light.'],
            ['Yousef Haddad', 'yousef.h', 'travel,architecture', 'amatoriale', 'ar', 'Reisen und Geometrie in der Stadt.'],
            ['Emma Lindqvist', 'emma.lq', 'nature,landscape', 'avanzato', 'en', 'Nordic landscapes and quiet forests.'],
            ['Paula Moreno', 'paula.mr', 'street,events', 'principiante', 'es', 'Fiestas y calles de Sevilla.'],
            ['Ben Carter', 'ben.cr', 'black-and-white,street', 'amatoriale', 'en', 'Monochrome street work, London.'],
            ['Chloé Girard', 'chloe.gd', 'still-life,creative', 'amatoriale', 'fr', 'Natures mortes colorées à la maison.'],
            ['Ivan Petrov', 'ivan.pt', 'architecture,night', 'principiante', 'pl', 'Nocne miasto i beton.'],
            ['Hana Suzuki', 'hana.sk', 'nature,animals', 'avanzato', 'en', 'Wildlife and macro, patient frames.'],
            ['Lucas Meyer', 'lucas.my', 'technique', 'amatoriale', 'de', 'Action und lange Brennweiten.'],
            ['Aisha Karim', 'aisha.kr', 'people,travel', 'amatoriale', 'ar', 'وجوه وأسفار، ضوء طبيعي.'],
        ];

        $all = [$admin, $demo];
        $karmas = [7, 4, 2, 3, 9, 1, 3, 2, 5];
        foreach (array_merge($authors, $extraAuthors) as $i => [$name, $username, $genres, $level, $locale, $bio]) {
            $u = $makeUser($name, $username, str_replace('.', '', $username).'@example.com', $locale, [
                'genres' => $genres, 'level' => $level, 'bio' => $bio,
                'karma' => $karmas[$i] ?? mt_rand(0, 9), 'createdAt' => $ago(90 - $i * 4),
                'avatarKey' => array_shift($avatarPool),
            ]);
            $all[] = $u;
        }
        $sara = $makeUser('Sara Lind', 'sara.lind', 'saralind@example.com', 'de', [
            'genres' => 'street,people', 'level' => 'principiante',
            'bio' => 'Neu hier! Smartphone-Fotografie in Leipzig.', 'createdAt' => $ago(2),
            'avatarKey' => array_shift($avatarPool),
        ]);
        $all[] = $sara;
        $this->em->flush();

        $io->text(sprintf('Utenti creati: %d (admin, demo, %d autori, sara.lind)', \count($all), \count($authors) + \count($extraAuthors)));

        // ------------------------------------------------------------------ foto
        $owners = array_values(array_filter($all, static fn (User $u): bool => 'ADMIN' !== $u->getRole()));
        $photos = [];
        $genreCount = [];
        foreach ($images as $i => $img) {
            $genre = $img['genre'];
            $c = $genreCount[$genre] = ($genreCount[$genre] ?? 0) + 1;
            $c--;
            $owner = $owners[$i % \count($owners)];
            $title = self::ADJ[$c % 12].' '.self::NOUNS[$genre][intdiv($c, 12) % 6];

            $p = (new Photo())
                ->setUser($owner)
                ->setTitle($title)
                ->setGenre($genre)
                ->setLang($owner->getLocale())
                ->setStorageKey($img['key'])
                ->setWidth($img['width'])
                ->setHeight($img['height'])
                ->setVisibility(mt_rand(0, 99) < 85 ? 'PUBLIC' : 'PRIVATE')
                ->setCreatedAt($ago(180 - $i * 0.7));
            if (mt_rand(0, 99) < 45) {
                $p->setDescription($pick(self::CAPTIONS));
            }
            if (mt_rand(0, 99) < 30) {
                [$lat, $lng, $exact, $place] = $pick(self::PLACES);
                $p->setLat($lat)->setLng($lng)->setGeoExact($exact)->setPlace($place);
            }
            $p->setLicense($pick(self::LICENSES));
            if ('ARR' !== $p->getLicense() && mt_rand(0, 1)) {
                $p->setWatermark(true);
            }
            $this->em->persist($p);
            $this->em->persist((new PhotoCategory())->setPhoto($p)->setGenre($genre)->setSection('')->setPosition(0));
            $photos[] = $p;
        }
        $this->em->flush();
        $io->text(sprintf('Foto create: %d', \count($photos)));

        // ---------------------------------------------------------------- serie
        $seriesTitles = ['Alpine Mornings', 'City Diagonals', 'Quiet Portraits', 'Coastal Light', 'Night Skies', 'Urban Geometry', 'Small Worlds'];
        foreach ($owners as $k => $owner) {
            if (0 !== $k % 2) {
                continue; // una serie ogni due utenti
            }
            $genre = self::GENRES[$k % \count(self::GENRES)];
            $series = (new Series())
                ->setUser($owner)
                ->setTitle($pick($seriesTitles))
                ->setGenre($genre)
                ->setStatus('DONE')
                ->setCreatedAt($ago(120 - $k * 3));
            $this->em->persist($series);
            $mine = array_values(array_filter($photos, static fn (Photo $p): bool => $p->getUser() === $owner));
            foreach (\array_slice($mine, 0, min(5, \count($mine))) as $pos => $p) {
                $p->setSeries($series);
            }
        }
        $this->em->flush();

        // -------------------------------------------------------------- commenti
        $comments = [];
        foreach ($photos as $p) {
            if ('PUBLIC' !== $p->getVisibility() || mt_rand(0, 99) > 55) {
                continue;
            }
            $n = mt_rand(1, 3);
            $candidates = array_values(array_filter($all, static fn (User $u): bool => $u !== $p->getUser()));
            for ($j = 0; $j < $n; $j++) {
                $author = $pick($candidates);
                $c = (new Comment())
                    ->setUser($author)->setPhoto($p)
                    ->setBody($pick(self::COMMENT_BODIES))
                    ->setLang($author->getLocale())
                    ->setCreatedAt($ago(mt_rand(1, 120)));
                $this->em->persist($c);
                $comments[] = $c;
            }
        }
        $this->em->flush();
        foreach (array_slice($comments, 0, (int) (\count($comments) * 0.25)) as $parent) {
            if (mt_rand(0, 99) > 60) {
                continue;
            }
            $reply = (new Comment())
                ->setUser($pick($all))->setPhoto($parent->getPhoto())->setParent($parent)
                ->setBody('Grazie del feedback! Ci provo al prossimo scatto.')
                ->setLang($parent->getLang())
                ->setCreatedAt($parent->getCreatedAt()->modify('+2 hours'));
            $this->em->persist($reply);
        }
        $this->em->flush();
        $io->text(sprintf('Commenti: %d', \count($comments)));

        // -------------------------------------------------------------- reazioni
        $seen = [];
        $reactions = 0;
        foreach ($photos as $p) {
            if ('PUBLIC' !== $p->getVisibility()) {
                continue;
            }
            $voters = array_filter($all, static fn (User $u): bool => $u !== $p->getUser());
            shuffle($voters);
            $voters = \array_slice($voters, 0, mt_rand(3, 12));
            foreach ($voters as $v) {
                $k = $v->getUsername().'|'.$p->getId()->toRfc4122();
                if (isset($seen[$k])) {
                    continue;
                }
                $seen[$k] = true;
                $this->em->persist((new Reaction())
                    ->setUser($v)->setPhoto($p)
                    ->setKind($pick(self::REACTIONS))
                    ->setCreatedAt($ago(mt_rand(1, 120))));
                $reactions++;
            }
        }
        $this->em->flush();
        $io->text(sprintf('Reazioni: %d', $reactions));

        // ---------------------------------------------------------------- follow
        $following = [];
        $follows = 0;
        foreach ($all as $a) {
            foreach ($all as $b) {
                if ($a === $b) {
                    continue;
                }
                if (mt_rand(0, 99) < 14) {
                    $key = $a->getUsername().'>'.$b->getUsername();
                    if (isset($following[$key])) {
                        continue;
                    }
                    $following[$key] = true;
                    $this->em->persist((new Follow())->setFollower($a)->setFollowed($b)->setCreatedAt($ago(mt_rand(1, 150))));
                    $follows++;
                }
            }
        }
        $extraFollow = $demo->getUsername().'>'.$all[2]->getUsername();
        if (!isset($following[$extraFollow])) {
            $this->em->persist((new Follow())->setFollower($demo)->setFollowed($all[2])->setCreatedAt($ago(30)));
            $following[$extraFollow] = true;
            $follows++;
        }
        $this->em->flush();
        $io->text(sprintf('Follow: %d', $follows));

        // ------------------------------------------------------------- salvati
        $saved = 0;
        foreach ($all as $u) {
            $pub = array_values(array_filter($photos, static fn (Photo $p): bool => 'PUBLIC' === $p->getVisibility() && $p->getUser() !== $u));
            shuffle($pub);
            foreach (\array_slice($pub, 0, mt_rand(0, 6)) as $p) {
                $this->em->persist((new SavedPhoto())->setUser($u)->setPhoto($p)->setCreatedAt($ago(mt_rand(1, 90))));
                $saved++;
            }
        }
        $this->em->flush();

        // -------------------------------------------------------------- sfide
        $challengeIds = [];
        $week = 7 * 86400;
        $starts = [$ago(3), $ago(10), $ago(-4)];
        $i = 0;
        foreach (self::CHALLENGES as $slug => $i18n) {
            $ch = (new Challenge())
                ->setSlug($slug)
                ->setI18n($i18n)
                ->setStartsAt($starts[$i])
                ->setEndsAt($starts[$i]->modify('+'.($week).' seconds'));
            $this->em->persist($ch);
            $challengeIds[$slug] = $ch;
            $i++;
        }
        $this->em->flush();
        $entries = 0;
        foreach ($challengeIds as $ch) {
            $pub = array_values(array_filter($photos, static fn (Photo $p): bool => 'PUBLIC' === $p->getVisibility()));
            shuffle($pub);
            foreach (\array_slice($pub, 0, mt_rand(4, 10)) as $p) {
                $this->em->persist((new ChallengeEntry())->setChallenge($ch)->setPhoto($p)->setUser($p->getUser())->setCreatedAt($ago(mt_rand(1, 20))));
                $entries++;
            }
        }
        $this->em->flush();
        $io->text(sprintf('Sfide: %d, iscrizioni: %d', \count($challengeIds), $entries));

        // ------------------------------------------------- candidati e voti
        $voters = [$admin, ...\array_slice($owners, 0, 6)];
        $candidates = 0;
        $pubPhotos = array_values(array_filter($photos, static fn (Photo $p): bool => 'PUBLIC' === $p->getVisibility()));
        shuffle($pubPhotos);
        foreach (\array_slice($pubPhotos, 0, 30) as $p) {
            $cand = (new Candidate())->setPhoto($p)->setProposer($p->getUser())->setCreatedAt($ago(mt_rand(1, 30)));
            $this->em->persist($cand);
            $v = 0;
            foreach ($voters as $vu) {
                if ($vu === $p->getUser() || mt_rand(0, 99) > 60) {
                    continue;
                }
                $this->em->persist((new Vote())->setCandidate($cand)->setUser($vu)->setCreatedAt($ago(mt_rand(1, 20))));
                $v++;
            }
            $cand->setVotes($v);
            $candidates++;
        }
        $this->em->flush();

        // --------------------------------------------- richieste e critiche
        $critiqueRequests = [];
        foreach (\array_slice($pubPhotos, 0, 10) as $p) {
            $req = (new CritiqueRequest())
                ->setPhoto($p)->setRequester($p->getUser())->setWanted(2)
                ->setQuestion($pick(['Cosa pensate della composizione?', 'Come vedete la gestione della luce?', 'Il taglio funziona o cambiereste il formato?']))
                ->setCreatedAt($ago(mt_rand(1, 15)));
            $this->em->persist($req);
            $critiqueRequests[] = $req;
        }
        $this->em->flush();
        foreach ($critiqueRequests as $idx => $req) {
            $author = $pick(array_values(array_filter($all, static fn (User $u): bool => $u !== $req->getRequester())));
            $this->em->persist((new Critique())
                ->setRequest($req)->setAuthor($author)
                ->setWorks(self::CRITIQUES[$idx % \count(self::CRITIQUES)])
                ->setTryNext('Halte in der nächsten Aufnahme den Horizont bewusst gerade.')
                ->setLang($author->getLocale())
                ->setHelpful($idx % 2 === 0 ? true : null)
                ->setCreatedAt($ago(mt_rand(1, 10))));
            $req->setStatus('DONE');
        }
        $this->em->flush();

        // ---------------------------------------------- conversazioni e messaggi
        $convs = 0;
        $msgs = 0;
        for ($c = 0; $c < 10; $c++) {
            $a = $pick($all);
            do {
                $b = $pick($all);
            } while ($b === $a);
            $conv = (new Conversation())->setA($a)->setB($b)->setCreatedAt($ago(mt_rand(5, 60)));
            $this->em->persist($conv);
            $last = $conv->getCreatedAt();
            $n = mt_rand(3, 7);
            for ($m = 0; $m < $n; $m++) {
                $sender = 0 === $m % 2 ? $a : $b;
                $last = $last->modify('+'.mt_rand(300, 7200).' seconds');
                $this->em->persist((new Message())
                    ->setConversation($conv)->setSender($sender)
                    ->setBody($pick([
                        'Danke für das Feedback zu meinem letzten Bild!',
                        'Wie hast du das Licht hinbekommen? Stativ?',
                        'Ich schaue mir dein Portfolio gleich an.',
                        'Wir sollten mal eine Serie zusammen machen.',
                        'Gibt es hier in der Nähe gute Spots?',
                    ]))
                    ->setReadAt($m < $n - 1 ? $last : null)
                    ->setCreatedAt($last));
                $msgs++;
            }
            $conv->setLastMessageAt($last);
            $convs++;
        }
        $this->em->flush();

        // ------------------------------------------------------- notifiche
        $notifTypes = ['reaction', 'comment', 'follow', 'critique', 'license', 'post'];
        $notifs = 0;
        foreach (\array_slice($pubPhotos, 0, 40) as $p) {
            $recipient = $p->getUser();
            $actor = $pick(array_values(array_filter($all, static fn (User $u): bool => $u !== $recipient)));
            $type = $pick($notifTypes);
            $this->em->persist((new Notification())
                ->setRecipient($recipient)->setActor($actor)->setPhoto($p)
                ->setType($type)
                ->setDetail('reaction' === $type ? '♥' : null)
                ->setReadAt(mt_rand(0, 1) ? $ago(mt_rand(0, 5)) : null)
                ->setCreatedAt($ago(mt_rand(0, 30))));
            $notifs++;
        }
        $this->em->flush();

        // ---------------------------------------------------- supporto
        $statuses = ['OPEN', 'WAITING', 'CLOSED'];
        $priorities = ['LOW', 'NORMAL', 'HIGH', 'URGENT'];
        $categories = ['account', 'billing', 'bug', 'content', 'other'];
        $tickets = 0;
        for ($t = 0; $t < 6; $t++) {
            $user = $pick($all);
            $ticket = (new SupportTicket())
                ->setNumber(1000 + $t)
                ->setToken(bin2hex(random_bytes(8)))
                ->setEmail($user->getEmail())->setName($user->getName())
                ->setCategory($pick($categories))->setSubject($pick([
                    'Non riesco a caricare una foto', 'Domanda sulla fatturazione',
                    'Il pulsante di reazione non risponde', 'Vorrei cambiare la mia email',
                ]))
                ->setStatus($pick($statuses))->setPriority($pick($priorities))
                ->setLocale($user->getLocale())->setContext([])
                ->setUser($user)->setLastUserAt($ago(mt_rand(1, 20)))
                ->setCreatedAt($ago(mt_rand(5, 40)))->setUpdatedAt($ago(mt_rand(0, 5)));
            $this->em->persist($ticket);
            $this->em->persist((new SupportMessage())
                ->setTicket($ticket)->setAuthor($user)->setBody('Ciao, ho questo problema e non riesco a risolverlo da solo.')
                ->setCreatedAt($ticket->getCreatedAt()));
            $this->em->persist((new SupportMessage())
                ->setTicket($ticket)->setAuthor($admin)->setStaff(true)
                ->setBody('Grazie per la segnalazione, ci stiamo lavorando. Ti aggiorniamo a breve.')
                ->setCreatedAt($ticket->getCreatedAt()->modify('+3 hours')));
            $tickets++;
        }
        $this->em->flush();

        // ------------------------------------------------------- pagamenti
        foreach ($all as $u) {
            if ('PRO' !== $u->getPlan()) {
                continue;
            }
            $this->em->persist((new Payment())
                ->setUser($u)->setStripeInvoiceId('in_'.bin2hex(random_bytes(6)))
                ->setStripeCustomerId('cus_'.bin2hex(random_bytes(6)))
                ->setNumber('FTS-'.mt_rand(10000, 99999))
                ->setUrl(null)->setStatus('paid')->setAmount(900)->setTax(171)
                ->setCurrency('eur')->setPlan('PRO')->setInterval('month')
                ->setCreatedAt($ago(mt_rand(5, 120))));
        }
        $this->em->flush();

        // --------------------------------------------------------- report
        foreach (\array_slice($pubPhotos, 0, 5) as $p) {
            $this->em->persist((new Report())
                ->setUser($pick($all))->setPhoto($p)
                ->setReason($pick(['rights', 'inappropriate', 'spam', 'harassment', 'ai_generated']))
                ->setNote('Segnalato per verifica.')
                ->setStatus($pick(['OPEN', 'RESOLVED', 'DISMISSED']))
                ->setCreatedAt($ago(mt_rand(1, 30))));
        }
        $this->em->flush();

        // ---------------------------------------------------------- eventi
        foreach ($all as $u) {
            $this->em->persist((new Event())->setUser($u)->setName('signup')->setCreatedAt($u->getCreatedAt()));
            $this->em->persist((new Event())->setUser($u)->setName('login')->setCreatedAt($u->getCreatedAt()->modify('+3 days')));
            $this->em->persist((new Event())->setUser($u)->setName('login')->setCreatedAt($ago(mt_rand(1, 60))));
        }
        $this->em->flush();

        // --------------------------------------------------- light e streak
        foreach ($all as $u) {
            $streak = mt_rand(0, 11);
            $u->setLight(mt_rand(40, 200))
                ->setStreak($streak)->setStreakBest($streak + mt_rand(1, 4))
                ->setLastActiveDay($ymd($streak > 0 ? new \DateTimeImmutable() : $ago(5)));
        }
        $demo->setLight(140)->setStreak(4)->setStreakBest(9)->setLastActiveDay($ymd($ago(1)));
        foreach ([[10, 'post', 'seed-post'], [5, 'comment', 'seed-c1'], [8, 'welcome', 'seed-w1'], [15, 'missions', 'seed-m1'], [1, 'like', 'seed-l1']] as $i => [$amount, $reason, $ref]) {
            $this->em->persist((new LightEntry())
                ->setUser($demo)->setAmount($amount)->setReason($reason)->setRef($ref)
                ->setDay($ymd($ago(1 + $i)))->setCreatedAt($ago(1 + $i)));
        }
        $this->em->flush();

        // -------------------------------------------------------- spotlight
        $spot = $pubPhotos[0];
        $this->em->persist((new Spotlight())
            ->setPhoto($spot)->setUser($spot->getUser())
            ->setStartsAt($ago(0.125))->setEndsAt($ago(-0.875)));
        $this->em->flush();

        // ------------------------------------------------------- portfolio
        $folioUsers = [$owners[0], $owners[1], $owners[4]];
        foreach ($folioUsers as $u) {
            $u->setPortfolioOn(true)->setPortfolioLayout($pick(['grid', 'columns', 'single']))
                ->setHeadline('Fotografo '.$u->getGenres())->setCity($pick(['Innsbruck', 'Milano', 'Rotterdam', 'London']))
                ->setWebsite('https://example.com')->setContactEmail($u->getEmail());
            $mine = array_values(array_filter($photos, static fn (Photo $p): bool => $p->getUser() === $u && 'PUBLIC' === $p->getVisibility()));
            foreach (\array_slice($mine, 0, 8) as $pos => $p) {
                $p->setPortfolioPos($pos);
            }
        }
        $this->em->flush();

        // ------------------------------------------------- richieste licenza
        foreach (\array_slice($pubPhotos, 3, 6) as $p) {
            $this->em->persist((new LicenseRequest())
                ->setPhoto($p)->setUser($pick($all))
                ->setUsage($pick(['editorial', 'commercial', 'personal', 'other']))
                ->setMessage('Vorrei usare questa foto per un progetto editoriale (online + stampa, 1 anno).')
                ->setStatus($pick(['OPEN', 'ACCEPTED', 'DECLINED']))
                ->setCreatedAt($ago(mt_rand(1, 25))));
        }
        $this->em->flush();

        // ------------------------------------------------------ post extra
        for ($e = 0; $e < 5; $e++) {
            $this->em->persist((new ExtraPost())
                ->setUser($demo)->setGrantedAt($ago(mt_rand(1, 20)))
                ->setExpiresAt($ago(-mt_rand(1, 10)))
                ->setUsedAt(mt_rand(0, 1) ? $ago(mt_rand(0, 5)) : null));
        }
        $this->em->flush();

        // ------------------------------------- analisi, esercizi, coach plan
        $demoPhotos = array_values(array_filter($photos, static fn (Photo $p): bool => $p->getUser() === $demo));
        foreach (\array_slice($demoPhotos, 0, 4) as $i => $p) {
            $analysis = (new Analysis())
                ->setPhoto($p)->setUser($demo)->setGenre($p->getGenre())
                ->setComposition(60 + $i * 8)->setLight(55 + $i * 9)
                ->setImpact(50 + $i * 10)->setTechnique(58 + $i * 8)
                ->setSummary('Klarer Fortschritt: die Komposition ist aufgeräumter und das Licht gibt Tiefe.')
                ->setStrengths(['Motiv gut erkennbar', 'Korrekte Belichtung'])
                ->setImprovements(['Bildränder vereinfachen', 'Lokalen Kontrast erhöhen'])
                ->setNextStep('Schalte das Gitter ein und richte den Horizont vor dem Auslösen gerade aus.')
                ->setProvider('simulated');
            $this->em->persist($analysis);
            $ex = (new Exercise())
                ->setUser($demo)->setAnalysis($analysis)
                ->setTitle('Eine Szene, drei Lichter')
                ->setInstructions('Dasselbe Motiv morgens, mittags und zur goldenen Stunde fotografieren.')
                ->setSkill('luce')
                ->setCreatedAt($p->getCreatedAt()->modify('+1 hour'));
            if ($i < 3) {
                $ex->setStatus('DONE')->setCompletedAt($p->getCreatedAt()->modify('+5 days'));
            }
            $this->em->persist($ex);
            $this->em->persist((new CoachPlan())
                ->setUser($demo)->setWeek($p->getCreatedAt()->modify('+1 week')->format('o-\WW'))
                ->setIssue($pick(['horizon', 'edges', 'flat_light']))
                ->setExercise($ex)
                ->setNote('Fokus dieser Woche.')
                ->setCreatedAt($p->getCreatedAt()->modify('+1 day')));
        }
        $this->em->flush();

        // ------------------------------------------------- richieste amicizia
        $frUsers = \array_slice($owners, 0, 8);
        for ($f = 0; $f < 8; $f += 2) {
            $this->em->persist((new FriendRequest())
                ->setFrom($frUsers[$f])->setTo($frUsers[$f + 1])
                ->setStatus($pick(['PENDING', 'ACCEPTED', 'DECLINED']))
                ->setCreatedAt($ago(mt_rand(1, 30))));
        }
        $this->em->flush();

        // -------------------------------------------------------- waitlist
        foreach (['fotograf1@example.com', 'fotografa2@example.com', 'lens@example.com', 'shutter@example.com'] as $mail) {
            $this->em->persist((new WaitlistEntry())->setEmail($mail)->setSource($pick(['de', 'it', 'en', 'fr']))->setCreatedAt($ago(mt_rand(1, 60))));
        }
        $this->em->flush();

        $io->success('Dati demo generati.');
        $io->table(['Account', 'Email', 'Password', 'Ruolo', 'Piano'], [
            ['Admin', 'admin@fotoshare.app', self::PASSWORD, 'ADMIN', 'PRO'],
            ['Demo', 'demo@fotoshare.app', self::PASSWORD, 'USER', 'FREE'],
            ['Autore', 'lenahfm@example.com (= username senza punto)', self::PASSWORD, 'USER', 'FREE'],
        ]);

        return Command::SUCCESS;
    }

    private function newUser(string $name, string $username, string $email, string $locale): User
    {
        return (new User())->setName($name)->setUsername($username)->setEmail($email)->setLocale($locale);
    }

    /** Svuota le tabelle applicative (tranne le migrazioni). */
    private function purge(SymfonyStyle $io): void
    {
        $conn = $this->em->getConnection();
        // listTableNames() puo' restituire i nomi gia' quotati: si normalizzano.
        $tables = array_values(array_filter(
            array_map(static fn (string $t): string => trim($t, '"'), $conn->createSchemaManager()->listTableNames()),
            static fn (string $t): bool => 'doctrine_migration_versions' !== $t,
        ));
        if ([] === $tables) {
            return;
        }
        $quoted = implode(', ', array_map(static fn (string $t): string => '"'.$t.'"', $tables));
        $conn->executeStatement('TRUNCATE TABLE '.$quoted.' CASCADE');
        $this->em->clear();
        $io->text(sprintf('Tabelle svuotate: %d', \count($tables)));
    }
}
