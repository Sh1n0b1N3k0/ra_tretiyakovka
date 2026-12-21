<?php
declare(strict_types=1);

namespace Enplus\Tests\Unit;

use Beta\Enplus\Booking\Install\PublicPagesInstaller;
use Beta\Enplus\Booking\Service\PublicPageUrl;
use function Enplus\Tests\assertSame;
use function Enplus\Tests\assertTrue;
use function Enplus\Tests\createSqliteConnection;

function removePublicPagesFixture(string $docRoot): void
{
    foreach (['booking/admin/index.php', 'booking/index.php', 'booking/extra.php'] as $file) {
        if (is_file($docRoot . '/' . $file)) {
            unlink($docRoot . '/' . $file);
        }
    }
    foreach (['booking/admin', 'booking', ''] as $directory) {
        $path = $docRoot . ($directory === '' ? '' : '/' . $directory);
        if (is_dir($path)) {
            rmdir($path);
        }
    }
}

function runPublicPagesUnitTests(): int
{
    $tests = [
        'login URL encodes local return URI and preserves existing query and fragment' => static function (): void {
            assertSame('/auth/?redirect=%2Fbooking%2F', PublicPageUrl::buildLoginUrl('/auth/', 'redirect', '/booking/'));
            assertSame(
                '/sso/?target=%2Fhome&redirect=%2Fbooking%2Fadmin%2F',
                PublicPageUrl::buildLoginUrl('/sso/?target=%2Fhome', 'redirect', '/booking/admin/')
            );
            assertSame(
                '/sso/?target=%2Fhome&redirect=%2Fbooking%2F#login',
                PublicPageUrl::buildLoginUrl('/sso/?target=%2Fhome#login', 'redirect', '/booking/')
            );
            assertSame(
                '/sso/?redirect=%2Fold&target=x',
                PublicPageUrl::buildLoginUrl('/sso/?redirect=%2Fold&target=x', 'redirect', '/booking/admin/')
            );
            assertSame('/sso/?redirect=%2Fbooking%2F', PublicPageUrl::buildLoginUrl('/sso/?', 'redirect', '/booking/'));
        },
        'open redirect and unsafe return values fall back to strict local URLs' => static function (): void {
            foreach (['https://evil.example/', '//evil.example/', '/\\evil.example/', ' /auth/'] as $unsafe) {
                assertSame('/auth/?redirect=%2Fbooking%2F', PublicPageUrl::buildLoginUrl($unsafe, 'redirect', '/booking/'));
            }
            assertSame('/auth/', PublicPageUrl::buildLoginUrl('/auth/', 'redirect', '//evil.example/'));
            assertSame('/auth/?redirect=%2Fbooking%2F', PublicPageUrl::buildLoginUrl('/auth/', 'next&evil=x', '/booking/'));
        },
        'installer creates exactly two canonical pages through the explicit module method' => static function (): void {
            createSqliteConnection();
            $root = dirname(__DIR__, 2);
            require_once $root . '/local/modules/enplus.booking/install/index.php';
            $docRoot = sys_get_temp_dir() . '/enplus-public-pages-' . bin2hex(random_bytes(6));
            assertTrue(mkdir($docRoot, 0755, true));
            $previousRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
            try {
                $_SERVER['DOCUMENT_ROOT'] = $docRoot;
                $result = (new \enplus_booking())->InstallPublicPages();
                assertSame([
                    $docRoot . '/booking/index.php',
                    $docRoot . '/booking/admin/index.php',
                ], $result['installed']);
                assertSame([], $result['skipped_existing']);
                foreach (['booking/index.php', 'booking/admin/index.php'] as $relativePath) {
                    assertSame(
                        file_get_contents($root . '/local/modules/enplus.booking/install/public/' . $relativePath),
                        file_get_contents($docRoot . '/' . $relativePath)
                    );
                }
            } finally {
                if ($previousRoot === null) {
                    unset($_SERVER['DOCUMENT_ROOT']);
                } else {
                    $_SERVER['DOCUMENT_ROOT'] = $previousRoot;
                }
                removePublicPagesFixture($docRoot);
            }
        },
        'repeat installer skips both existing files and preserves manual changes and unrelated files' => static function (): void {
            $docRoot = sys_get_temp_dir() . '/enplus-public-pages-' . bin2hex(random_bytes(6));
            assertTrue(mkdir($docRoot, 0755, true));
            try {
                PublicPagesInstaller::install($docRoot);
                $marker = "<?php\n// Existing site page marker\n";
                file_put_contents($docRoot . '/booking/index.php', $marker);
                file_put_contents($docRoot . '/booking/extra.php', '<?php // Existing unrelated page');
                $result = PublicPagesInstaller::install($docRoot);
                assertSame([], $result['installed']);
                assertSame([
                    $docRoot . '/booking/index.php',
                    $docRoot . '/booking/admin/index.php',
                ], $result['skipped_existing']);
                assertSame($marker, file_get_contents($docRoot . '/booking/index.php'));
                assertTrue(is_file($docRoot . '/booking/extra.php'));
            } finally {
                removePublicPagesFixture($docRoot);
            }
        },
        'DoInstall leaves site pages untouched and canonical pages perform guards before headers' => static function (): void {
            $root = dirname(__DIR__, 2);
            $installerSource = file_get_contents($root . '/local/modules/enplus.booking/install/index.php');
            $doInstall = explode('public function DoUninstall', explode('public function DoInstall', $installerSource)[1])[0];
            assertTrue(!str_contains($doInstall, 'InstallPublicPages'));

            foreach (['booking/index.php', 'booking/admin/index.php'] as $relativePath) {
                $source = file_get_contents($root . '/local/modules/enplus.booking/install/public/' . $relativePath);
                $prologPosition = strpos($source, 'prolog_before.php');
                $headerPosition = strpos($source, "bitrix/header.php");
                $redirectPosition = strpos($source, 'LocalRedirect');
                assertTrue($prologPosition !== false && $headerPosition !== false && $prologPosition < $headerPosition);
                assertTrue($redirectPosition !== false && $redirectPosition < $headerPosition);
                assertTrue(!str_contains($source, '_nav.php'));
            }
            $adminSource = file_get_contents($root . '/local/modules/enplus.booking/install/public/booking/admin/index.php');
            assertTrue(str_contains($adminSource, 'BookingAccessPolicy::class'));
            assertTrue(str_contains($adminSource, 'UserModel::createFromId'));
            assertTrue(str_contains($adminSource, 'ACTION_ADMIN_WORKSPACE'));
            $deniedStatusPosition = strpos($adminSource, 'setStatus(403)');
            $adminHeaderPosition = strpos($adminSource, "bitrix/header.php");
            assertTrue(
                $deniedStatusPosition !== false
                && $adminHeaderPosition !== false
                && $deniedStatusPosition < $adminHeaderPosition
            );

            $include = file_get_contents($root . '/local/modules/enplus.booking/include.php');
            assertTrue(str_contains($include, "'Beta\\Enplus\\Booking\\Install\\PublicPagesInstaller'"));
            assertTrue(str_contains($include, "'Beta\\Enplus\\Booking\\Service\\PublicPageUrl'"));
        },
    ];

    foreach ($tests as $name => $test) {
        $test();
        echo "OK Public pages unit: {$name}\n";
    }

    return count($tests);
}
