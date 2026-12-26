<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Controller;

use OCA\RecipeTools\Service\BookBuilder;
use OCA\RecipeTools\Service\RecipeLibrary;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class PrintController extends Controller {
    private const OUT_FOLDER = 'Cookbook PDFs';

    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private IRootFolder $rootFolder,
        private IConfig $config,
        private RecipeLibrary $library,
        private BookBuilder $builder,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    /** Categories and how many recipes are in each, for the checkboxes. */
    #[NoAdminRequired]
    public function categories(): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
        }
        $counts = [];
        foreach ($this->library->recipes($user->getUID()) as $r) {
            $counts[$r['category']] = ($counts[$r['category']] ?? 0) + 1;
        }
        uksort($counts, function ($a, $b) {
            if ($a === 'Uncategorized' || $b === 'Uncategorized') {
                return ($a === 'Uncategorized') <=> ($b === 'Uncategorized');
            }
            return strnatcasecmp($a, $b);
        });
        $list = [];
        foreach ($counts as $name => $n) {
            $list[] = ['name' => $name, 'count' => $n];
        }
        return new JSONResponse([
            'categories' => $list,
            'total' => array_sum($counts),
            'defaultTitle' => ($user->getDisplayName() ?: $user->getUID()) . "'s Cookbook",
        ]);
    }

    /** Builds the PDF and saves it to the user's "Cookbook PDFs" folder. */
    #[NoAdminRequired]
    #[UserRateLimit(limit: 20, period: 3600)]
    public function build(string $title = '', array $categories = [], string $photos = 'full'): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
        }
        $uid = $user->getUID();
        $title = trim(mb_substr(trim($title), 0, 80)) ?: (($user->getDisplayName() ?: $uid) . "'s Cookbook");
        if (!in_array($photos, ['full', 'small', 'none'], true)) {
            $photos = 'full';
        }
        $wanted = array_flip(array_map('strval', $categories));

        $recipes = $this->library->recipes($uid);
        if ($wanted) {
            $recipes = array_values(array_filter($recipes, fn ($r) => isset($wanted[$r['category']])));
        }
        if (!$recipes) {
            return new JSONResponse(['error' => 'No recipes found for that choice.'], Http::STATUS_BAD_REQUEST);
        }

        ignore_user_abort(true);
        @set_time_limit(0);
        $now = new \DateTime('now', $this->timeZone($uid));
        $started = microtime(true);
        try {
            $book = $this->builder->build($recipes, $title, $photos, $now->format('F j, Y'));
        } catch (\Throwable $e) {
            $this->logger->error('Recipe Tools: building the cookbook PDF failed', ['exception' => $e]);
            return new JSONResponse(['error' => 'The PDF could not be built. Details are in the Nextcloud log.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }

        try {
            $userFolder = $this->rootFolder->getUserFolder($uid);
            $out = $userFolder->nodeExists(self::OUT_FOLDER) ? $userFolder->get(self::OUT_FOLDER) : $userFolder->newFolder(self::OUT_FOLDER);
            if (!($out instanceof Folder)) {
                throw new \RuntimeException(self::OUT_FOLDER . ' is not a folder');
            }
            $base = (preg_replace('/[\\\\\/:*?"<>|]+/', '', $title) ?: 'Cookbook') . ' - ' . $now->format('Y-m-d Hi');
            $name = $base . '.pdf';
            for ($n = 2; $out->nodeExists($name); $n++) {
                $name = $base . ' (' . $n . ').pdf';
            }
            $file = $out->newFile($name, $book['pdf']);
        } catch (\Throwable $e) {
            $this->logger->error('Recipe Tools: saving the cookbook PDF failed', ['exception' => $e]);
            return new JSONResponse(['error' => 'The PDF was built but could not be saved to your Files.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }

        return new JSONResponse([
            'status' => 'done',
            'fileId' => $file->getId(),
            'folder' => '/' . self::OUT_FOLDER,
            'name' => $name,
            'path' => '/' . self::OUT_FOLDER . '/' . $name,
            'pages' => $book['pages'],
            'recipes' => count($recipes),
            'megabytes' => round(strlen($book['pdf']) / 1048576, 1),
            'seconds' => round(microtime(true) - $started),
        ]);
    }

    private function timeZone(string $uid): \DateTimeZone {
        $tz = (string)$this->config->getUserValue($uid, 'core', 'timezone', '');
        try {
            return new \DateTimeZone($tz !== '' ? $tz : date_default_timezone_get());
        } catch (\Throwable) {
            return new \DateTimeZone('UTC');
        }
    }
}
