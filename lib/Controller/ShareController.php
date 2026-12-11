<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;

class ShareController extends Controller {
    public function __construct(
        string $appName,
        IRequest $request,
        private IUserSession $userSession,
        private IRootFolder $rootFolder,
        private IMailer $mailer,
        private LoggerInterface $logger,
    ) {
        parent::__construct($appName, $request);
    }

    #[NoAdminRequired]
    #[UserRateLimit(limit: 30, period: 3600)]
    public function share(int $recipeId, string $to, string $note = ''): JSONResponse {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(['error' => 'Not logged in'], Http::STATUS_UNAUTHORIZED);
        }
        $to = trim($to);
        if (!$this->mailer->validateMailAddress($to)) {
            return new JSONResponse(['error' => 'That email address does not look right.'], Http::STATUS_BAD_REQUEST);
        }
        $note = mb_substr(trim($note), 0, 1000);

        // Cookbook's recipe id is the id of the recipe's folder in the user's files.
        $nodes = $this->rootFolder->getUserFolder($user->getUID())->getById($recipeId);
        $folder = $nodes[0] ?? null;
        if (!($folder instanceof Folder) || !$folder->nodeExists('recipe.json')) {
            return new JSONResponse(['error' => 'Recipe not found.'], Http::STATUS_NOT_FOUND);
        }
        $recipe = json_decode($folder->get('recipe.json')->getContent(), true);
        if (!is_array($recipe)) {
            return new JSONResponse(['error' => 'This recipe file could not be read.'], Http::STATUS_UNPROCESSABLE_ENTITY);
        }

        $name = trim((string)($recipe['name'] ?? 'A recipe'));
        $sender = $user->getDisplayName() ?: $user->getUID();

        $tpl = $this->mailer->createEMailTemplate('recipetools.share', ['recipe' => $name]);
        $tpl->setSubject($sender . ' shared a recipe with you: ' . $name);
        $tpl->addHeader();
        if (trim($note) === '' || trim($note) === 'Here is a recipe for:') {
            $note = 'Here is a recipe for: ' . $name;
        }
        $noteLine = trim($note);
        // Note first, a dividing line, then the recipe title and description in one block (small gaps).
        $html = '<div style="text-align:left">' . nl2br(htmlspecialchars($noteLine)) . '</div>'
            . '<hr style="border:0;border-top:1px solid #cccccc;margin:32px 0 12px 0">'
            . '<div style="text-align:center;font-size:24px;font-weight:bold;color:#222222;margin:8px 0">' . htmlspecialchars($name) . '</div>';
        $plain = $noteLine . PHP_EOL . '----------------------------------------' . PHP_EOL . PHP_EOL . $name;
        if (!empty($recipe['description'])) {
            $desc = trim(strip_tags((string)$recipe['description']));
            $html .= '<div style="text-align:left;margin-top:8px">' . nl2br(htmlspecialchars($desc)) . '</div>';
            $plain .= PHP_EOL . PHP_EOL . $desc;
        }
        $tpl->addBodyText($html, $plain);

        $facts = [];
        if (!empty($recipe['recipeYield'])) {
            $facts[] = 'Serves: ' . (is_array($recipe['recipeYield']) ? implode(', ', $recipe['recipeYield']) : $recipe['recipeYield']);
        }
        foreach (['prepTime' => 'Prep', 'cookTime' => 'Cook', 'totalTime' => 'Total'] as $key => $label) {
            $t = $this->duration($recipe[$key] ?? null);
            if ($t !== '') {
                $facts[] = $label . ': ' . $t;
            }
        }
        if ($facts) {
            $tpl->addBodyText(implode('   ·   ', $facts));
        }

        $ingredients = array_values(array_filter(array_map(fn ($i) => trim(strip_tags((string)$i)), (array)($recipe['recipeIngredient'] ?? []))));
        if ($ingredients) {
            $tpl->addBodyText('<b><u>Ingredients</u></b>', 'Ingredients');
            foreach ($ingredients as $ing) {
                $tpl->addBodyListItem($ing);
            }
        }

        $steps = $this->steps($recipe['recipeInstructions'] ?? []);
        if ($steps) {
            $tpl->addBodyText('<b><u>Directions</u></b>', 'Directions');
            foreach ($steps as $n => $step) {
                $line = (string)($n + 1) . '. ' . $step;
                $tpl->addBodyText('<div style="text-align:left">' . htmlspecialchars($line) . '</div>', $line);
            }
        }

        if (!empty($recipe['url']) && filter_var($recipe['url'], FILTER_VALIDATE_URL)) {
            $tpl->addBodyText('Original recipe: ' . $recipe['url']);
        }
        $tpl->addFooter('Shared from ' . $sender . "'s Nextcloud Cookbook");

        $message = $this->mailer->createMessage();
        $message->setTo([$to]);
        $email = $user->getEMailAddress();
        if ($email) {
            $message->setReplyTo([$email => $sender]);
        }
        $message->useTemplate($tpl);

        if ($folder->nodeExists('full.jpg')) {
            $photo = $folder->get('full.jpg');
            $message->attach($this->mailer->createAttachment($photo->getContent(), $this->fileName($name) . '.jpg', 'image/jpeg'));
        }

        try {
            $failed = $this->mailer->send($message);
        } catch (\Throwable $e) {
            $this->logger->error('Recipe Tools: sending recipe failed', ['exception' => $e]);
            return new JSONResponse(['error' => 'The email could not be sent. Check the Nextcloud email settings.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
        if (!empty($failed)) {
            return new JSONResponse(['error' => 'The mail server refused the address.'], Http::STATUS_INTERNAL_SERVER_ERROR);
        }
        return new JSONResponse(['status' => 'sent', 'recipe' => $name, 'to' => $to]);
    }

    /** "PT1H30M" -> "1 hr 30 min" */
    private function duration($iso): string {
        if (!is_string($iso) || $iso === '') {
            return '';
        }
        try {
            $i = new \DateInterval($iso);
        } catch (\Throwable) {
            return '';
        }
        $h = $i->d * 24 + $i->h;
        $parts = [];
        if ($h > 0) {
            $parts[] = $h . ' hr';
        }
        if ($i->i > 0) {
            $parts[] = $i->i . ' min';
        }
        return implode(' ', $parts);
    }

    /** Accepts plain strings, HowToStep objects and HowToSection objects. */
    private function steps($instructions): array {
        $out = [];
        if (is_string($instructions)) {
            $instructions = preg_split('/\r?\n+/', $instructions);
        }
        foreach ((array)$instructions as $item) {
            if (is_string($item)) {
                $out[] = $item;
            } elseif (is_array($item) && isset($item['itemListElement'])) {
                $out = array_merge($out, $this->steps($item['itemListElement']));
            } elseif (is_array($item) && isset($item['text'])) {
                $out[] = (string)$item['text'];
            }
        }
        return array_values(array_filter(array_map(fn ($s) => trim(strip_tags((string)$s)), $out)));
    }

    private function fileName(string $name): string {
        $clean = preg_replace('/[^A-Za-z0-9 _-]+/', '', $name) ?: 'recipe';
        return trim(mb_substr($clean, 0, 60));
    }
}
