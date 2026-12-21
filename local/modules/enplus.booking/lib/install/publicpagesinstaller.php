<?php
declare(strict_types=1);

namespace Beta\Enplus\Booking\Install;

use InvalidArgumentException;
use RuntimeException;

final class PublicPagesInstaller
{
    private const FILES = [
        'booking/index.php',
        'booking/admin/index.php',
    ];

    public static function install(string $docRoot): array
    {
        $docRoot = rtrim(trim($docRoot), '/\\');
        if ($docRoot === '' || !is_dir($docRoot)) {
            throw new InvalidArgumentException('Document root must be an existing directory');
        }

        $result = [
            'installed' => [],
            'skipped_existing' => [],
        ];
        $sourceRoot = dirname(__DIR__, 2) . '/install/public';

        foreach (self::FILES as $relativePath) {
            $source = $sourceRoot . '/' . $relativePath;
            $target = $docRoot . '/' . $relativePath;
            if (is_file($target)) {
                $result['skipped_existing'][] = $target;
                continue;
            }
            if (!is_file($source)) {
                throw new RuntimeException('Public page source is missing: ' . $relativePath);
            }

            $targetDirectory = dirname($target);
            if (!is_dir($targetDirectory) && !mkdir($targetDirectory, 0755, true) && !is_dir($targetDirectory)) {
                throw new RuntimeException('Cannot create public page directory: ' . $targetDirectory);
            }
            if (!copy($source, $target)) {
                throw new RuntimeException('Cannot install public page: ' . $relativePath);
            }

            $result['installed'][] = $target;
        }

        return $result;
    }
}
