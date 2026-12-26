<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Listener;

use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;
use OCP\Util;

/** Loads the Share and Print Cookbook button scripts, but only on Cookbook pages. @template-implements IEventListener<Event> */
class LoadShareButton implements IEventListener {
    public function __construct(private IRequest $request) {
    }

    public function handle(Event $event): void {
        if (!($event instanceof BeforeTemplateRenderedEvent) || !$event->isLoggedIn()) {
            return;
        }
        $path = $this->request->getPathInfo() ?: $this->request->getRequestUri();
        if (strpos((string)$path, '/apps/cookbook') === false) {
            return;
        }
        Util::addScript('recipetools', 'share');
        Util::addScript('recipetools', 'print');
        Util::addStyle('recipetools', 'share');
    }
}
