<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Service;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;

/** Reads a user's Cookbook recipes straight from their recipe folder (read-only). */
class RecipeLibrary {
    public function __construct(
        private IRootFolder $rootFolder,
        private IConfig $config,
    ) {
    }

    /**
     * @return list<array{name: string, category: string, data: array, photo: callable}>
     */
    public function recipes(string $uid): array {
        $path = (string)$this->config->getUserValue($uid, 'cookbook', 'folder', '/Recipes');
        $userFolder = $this->rootFolder->getUserFolder($uid);
        try {
            $root = $userFolder->get(ltrim($path, '/'));
        } catch (\Throwable) {
            return [];
        }
        if (!($root instanceof Folder)) {
            return [];
        }
        $out = [];
        foreach ($root->getDirectoryListing() as $node) {
            if (!($node instanceof Folder) || !$node->nodeExists('recipe.json')) {
                continue;
            }
            try {
                $data = json_decode($node->get('recipe.json')->getContent(), true);
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($data)) {
                continue;
            }
            $name = trim((string)($data['name'] ?? '')) ?: $node->getName();
            $out[] = [
                'name' => $name,
                'category' => RecipeText::category($data),
                'data' => $data,
                'photo' => fn (string $size) => $this->photo($node, $size),
            ];
        }
        return $out;
    }

    /** JPEG bytes for the recipe photo, shrunk so the PDF stays a sensible size. */
    private function photo(Folder $folder, string $size): ?string {
        try {
            if ($size === 'small' && $folder->nodeExists('thumb.jpg')) {
                $thumb = $folder->get('thumb.jpg');
                if ($thumb instanceof File && $thumb->getSize() > 0) {
                    $small = $this->shrink($thumb->getContent(), 500);
                    if ($small !== null) {
                        return $small;
                    }
                }
            }
            if (!$folder->nodeExists('full.jpg')) {
                return null;
            }
            $file = $folder->get('full.jpg');
            if (!($file instanceof File) || $file->getSize() === 0) {
                return null;
            }
            $bytes = $file->getContent();
        } catch (\Throwable) {
            return null;
        }
        return $this->shrink($bytes, $size === 'small' ? 500 : 1400);
    }

    private function shrink(string $bytes, int $maxWidth): ?string {
        $info = @getimagesizefromstring($bytes);
        if (!$info) {
            return null;
        }
        $isJpeg = ($info[2] ?? 0) === IMAGETYPE_JPEG;
        if ($isJpeg && $info[0] <= $maxWidth && strlen($bytes) < 600000) {
            return $bytes;
        }
        if (!function_exists('imagecreatefromstring')) {
            return $isJpeg ? $bytes : null;
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        if (imagesx($img) > $maxWidth) {
            $scaled = imagescale($img, $maxWidth);
            if ($scaled !== false) {
                $img = $scaled;
            }
        }
        ob_start();
        imagejpeg($img, null, 82);
        return ob_get_clean() ?: null;
    }
}
