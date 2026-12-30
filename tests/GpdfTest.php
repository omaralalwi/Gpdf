<?php

namespace Omaralalwi\Gpdf\Tests;

use ArPHP\I18N\Arabic;
use Omaralalwi\Gpdf\Builders\PdfBuilder;
use Omaralalwi\Gpdf\Factories\DompdfFactory;
use Omaralalwi\Gpdf\Services\LocalFileService;
use Omaralalwi\Gpdf\Utilities\Helpers;
use Omaralalwi\Gpdf\Gpdf;
use Omaralalwi\Gpdf\GpdfConfig;
use PHPUnit\Framework\TestCase;
use Omaralalwi\Gpdf\Enums\{GpdfDefaultSettings, GpdfSettingKeys, GpdfDefaultSupportedFonts};

class GpdfTest extends TestCase
{
    protected $config;

    protected function setUp(): void
    {
        $this->config = new GpdfConfig([
            GpdfSettingKeys::FONT_DIR => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::FONT_CACHE => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::DEFAULT_FONT => GpdfDefaultSupportedFonts::DEJAVU_SANS,
            GpdfSettingKeys::IS_JAVASCRIPT_ENABLED => true,
            GpdfSettingKeys::SHOW_NUMBERS_AS_HINDI => false,
        ]);
    }

    public function testConfigFileExists()
    {
        $configFile = $this->config->getDefaultConfigFile();
        $configFileExists = file_exists($configFile);
        $configFileContent = $configFileExists ? file_get_contents($configFile) : null;

        echo PHP_EOL;
        echo "Config file exists : " . ($configFileExists ? "Yes" : "No") . PHP_EOL;
        echo "Config file is available : " . ($configFileContent ? "Yes it is available" : "Not available") . PHP_EOL;

        $this->assertTrue($configFileExists);
        $this->assertTrue(!is_null($configFileContent));
    }

    public function testConfigFileKeys()
    {
        $gpdf = new Gpdf($this->config);
        $fontPath = realpath(__DIR__ . $gpdf->getConfig()->get(GpdfSettingKeys::FONT_DIR));
        $defaultFont = $gpdf->getConfig()->get(GpdfSettingKeys::DEFAULT_FONT);

        $this->assertDirectoryExists($fontPath, "Font directory does not exist: $fontPath");
        $this->assertTrue(!is_null($fontPath));
        $this->assertTrue(!is_null($defaultFont));
    }

    public function testRemoteFetchIsDisabledByDefault()
    {
        $config = new GpdfConfig([
            GpdfSettingKeys::FONT_DIR => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::FONT_CACHE => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::DEFAULT_FONT => GpdfDefaultSupportedFonts::DEJAVU_SANS,
        ]);
        $gpdf = new Gpdf($config);

        $this->assertFalse(
            $gpdf->getConfig()->get(GpdfSettingKeys::IS_REMOTE_ENABLED),
            'IS_REMOTE_ENABLED must default to false to prevent SSRF via remote image/font/CSS URLs in caller-supplied HTML.'
        );
        $this->assertSame(
            GpdfDefaultSettings::IS_REMOTE_ENABLED,
            false,
            'GpdfDefaultSettings::IS_REMOTE_ENABLED default changed; re-check the SSRF implications before loosening it.'
        );
    }

    public function testCreatePdf()
    {
        $gpdf = new Gpdf($this->config);
        $pdfContent = "<h1> Hello World </h1>";
        $pdf = $gpdf->generate($pdfContent);

        $this->assertNotEmpty($pdf);
    }

    public function testArabicContent()
    {
        $gpdf = new Gpdf($this->config);
        $pdfContent = "<h1>مرحبا بكم</h1>";
        $pdf = $gpdf->generate($pdfContent);

        $this->assertNotEmpty($pdf, "PDF content should not be empty");
        $this->assertStringContainsString('%PDF', $pdf, "PDF content does not contain valid PDF header");
    }

    public function testMultilineArabicLinesAreLockedAgainstReversal()
    {
        // Regression for https://github.com/omaralalwi/Gpdf/issues/18
        // Long Arabic wrapped by the shaper into several lines must be emitted
        // as white-space:nowrap spans so the PDF engine cannot re-wrap (and
        // thereby vertically reverse) a visually-ordered line.
        $config = new GpdfConfig([
            GpdfSettingKeys::FONT_DIR => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::FONT_CACHE => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::DEFAULT_FONT => GpdfDefaultSupportedFonts::DEJAVU_SANS,
            GpdfSettingKeys::MAX_CHARS_PER_LINE => 10, // force multiple shaped lines
        ]);

        $dompdf = \Omaralalwi\Gpdf\Factories\DompdfFactory::create($config);
        $builder = new PdfBuilder($dompdf, $config);

        $longArabic = 'تُعدّ اللغة العربية واحدة من أقدم اللغات السامية وأكثرها استخدامًا في العالم';
        $formatted = $builder->formatArabic("<td>{$longArabic}</td>");

        $this->assertStringContainsString('white-space: nowrap', $formatted, 'Shaped lines must be locked with nowrap');
        $this->assertGreaterThan(1, substr_count($formatted, '<br'), 'Long Arabic should produce several locked lines');
        // every locked <span> must be balanced (no orphaned/unwrapped shaped line)
        $this->assertSame(
            substr_count($formatted, '<span style="white-space: nowrap;">'),
            substr_count($formatted, '</span>'),
            'Each shaped line must be wrapped in exactly one nowrap span'
        );

        // and the full pipeline still produces a valid PDF
        $pdf = (new Gpdf($config))->generate("<table><tr><td>{$longArabic}</td></tr></table>");
        $this->assertStringContainsString('%PDF', $pdf);
    }

    public function testArabicPercentSignDoesNotHideContent()
    {
        // Regression for https://github.com/omaralalwi/Gpdf/issues/13
        // "٪" (U+066A) lives in the Arabic block but has no glyph form, so the
        // shaper used to emit a malformed "&#x;" entity and swallow the text
        // around it. It must now behave exactly like the ASCII "%".
        $builder = $this->makeBuilder();

        $this->assertSame(
            $builder->formatArabic('<p>احصل على خصم 10% اليوم</p>'),
            $builder->formatArabic('<p>احصل على خصم 10٪ اليوم</p>'),
            'The Arabic percent sign must render like the ASCII percent sign'
        );

        $pdf = (new Gpdf($this->config))->generate('<p>احصل على خصم 10٪ اليوم</p>');
        $this->assertStringStartsWith('%PDF', $pdf, 'Output must be a PDF, not a caught error string');
    }

    public function testArabicIndicNumbersKeepTheirOrder()
    {
        // Regression for https://github.com/omaralalwi/Gpdf/issues/12
        // The shaper flushes each run of digits separately, so a separator used
        // to split "١٠.٥٧" into two runs that came out reversed as "٧٥.٠١".
        $shaped = $this->makeBuilder()->formatArabic('<p>المبلغ ١٠.٥٧ ريال</p>');

        $this->assertStringContainsString('10.57', $shaped, 'The number must keep its order');
        $this->assertStringNotContainsString('75.01', $shaped, 'The number must not be reversed');

        $grouped = $this->makeBuilder()->formatArabic('<p>قيمة ١٢٣٬٤٥٦٫٧٨ ريال</p>');
        $this->assertStringContainsString('123,456.78', $grouped, 'Grouped numbers must keep their order');
    }

    public function testArabicIndicNumbersKeepTheirOrderAsHindi()
    {
        // Same as above with SHOW_NUMBERS_AS_HINDI enabled: the number is
        // restored in Arabic-Indic digits, still in reading order.
        $config = $this->makeConfig([GpdfSettingKeys::SHOW_NUMBERS_AS_HINDI => true]);
        $shaped = $this->makeBuilder($config)->formatArabic('<p>المبلغ ١٠.٥٧ ريال</p>');

        $this->assertStringContainsString('١٠.٥٧', $shaped, 'Hindi numerals must keep their order');
    }

    public function testPersianLetterVariantsRenderAsArabic()
    {
        // Regression for https://github.com/omaralalwi/Gpdf/issues/11
        // Arabic typed on a Persian/Urdu keyboard uses letters arIdentify() does
        // not scan for, which split one run into fragments that were each
        // reversed on their own and scrambled the sentence.
        $builder = $this->makeBuilder();

        $this->assertSame(
            $builder->formatArabic('<span>جهاز نقطة البيع</span>'),
            $builder->formatArabic('<span>جھاز نقطة البیع</span>'),
            'Persian letter variants must render as their Arabic equivalents'
        );

        $this->assertSame(
            $builder->formatArabic('<p>كتاب جديد</p>'),
            $builder->formatArabic('<p>کتاب جديد</p>'),
            'Keheh must render as Arabic kaf'
        );
    }

    public function testStandaloneNumbersKeepTheConfiguredNumeralSystem()
    {
        // A number with no Arabic letters beside it is still an Arabic fragment,
        // so it must keep its order AND the configured numeral system.
        $hindi = $this->makeBuilder($this->makeConfig([GpdfSettingKeys::SHOW_NUMBERS_AS_HINDI => true]));
        $this->assertStringContainsString('١٢٣٤', $hindi->formatArabic('<p>١٢٣٤</p>'));
        $this->assertStringContainsString('١٠.٥٧', $hindi->formatArabic('<td>١٠.٥٧</td>'));

        $ascii = $this->makeBuilder();
        $this->assertStringContainsString('1234', $ascii->formatArabic('<p>١٢٣٤</p>'));
    }

    public function testMarkupOutsideArabicFragmentsIsUntouched()
    {
        $builder = $this->makeBuilder();

        // numbers living in markup must survive the number protection unchanged
        $this->assertSame(
            '<p>Total: 10.57 USD</p>',
            $builder->formatArabic('<p>Total: 10.57 USD</p>'),
            'Documents without Arabic must pass through unchanged'
        );
        $this->assertStringContainsString(
            'style="width:10.5px"',
            $builder->formatArabic('<p style="width:10.5px">نص عربي هنا</p>'),
            'CSS values must not be rewritten'
        );
        $this->assertStringContainsString(
            'colspan="2"',
            $builder->formatArabic('<td colspan="2">عربي</td>'),
            'Attributes must not be rewritten'
        );
    }

    private function makeConfig(array $overrides = []): GpdfConfig
    {
        return new GpdfConfig(array_merge([
            GpdfSettingKeys::FONT_DIR => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::FONT_CACHE => realpath(__DIR__ . '/assets/fonts/'),
            GpdfSettingKeys::DEFAULT_FONT => GpdfDefaultSupportedFonts::DEJAVU_SANS,
            GpdfSettingKeys::SHOW_NUMBERS_AS_HINDI => false,
        ], $overrides));
    }

    private function makeBuilder(?GpdfConfig $config = null): PdfBuilder
    {
        $config = $config ?? $this->makeConfig();

        return new PdfBuilder(\Omaralalwi\Gpdf\Factories\DompdfFactory::create($config), $config);
    }

    public function testUtf8GlyphsCalledWithSpecificParams()
    {
        $arabicMock = $this->createMock(Arabic::class);

        $arabicMock->expects($this->once())
                   ->method('utf8Glyphs')
                   ->with(
                       $this->equalTo('الجزائر 1234'),
                       $this->equalTo(100),
                       $this->equalTo(false),
                       $this->equalTo(true)
                   )
                   ->willReturn('convertedText');

        $pdfBuilder = $this->createPartialMock(PdfBuilder::class, ['formatArabic']);
        
        $pdfBuilder->expects($this->any())
                   ->method('formatArabic')
                   ->willReturnCallback(function($htmlContent) use ($arabicMock) {
                       return $arabicMock->utf8Glyphs('الجزائر 1234', 100, false, true);
                   });

        $htmlContent = '<p>الجزائر 1234</p>';
        $result = $pdfBuilder->formatArabic($htmlContent);

        $this->assertEquals('convertedText', $result);
    }

    public function testGenerateFileNameRejectsTraversal(): void
    {
        $this->assertSame('invoice-2026.pdf', DompdfFactory::generateFileName('invoice-2026'));
        $this->assertSame('users/5/invoice.pdf', DompdfFactory::generateFileName('users/5/invoice'));

        foreach (['../escaped', 'sub/../../escaped', '..\\escaped', '..', "bad\0name"] as $invalid) {
            try {
                DompdfFactory::generateFileName($invalid);
                $this->fail('Expected InvalidArgumentException for file name: ' . json_encode($invalid));
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testLocalStoreRejectsTraversalAndAllowsValidPaths(): void
    {
        $baseDir = $this->makeTempDir();
        $rootDir = $baseDir . '/app';
        mkdir($rootDir . '/downloads', 0755, true);
        file_put_contents($baseDir . '/victim.pdf', 'ORIGINAL');
        $service = $this->localServiceRootedAt($rootDir);

        try {
            foreach (['../victim.pdf', '../../victim.pdf', 'sub/file.pdf', 'sub\\file.pdf', '..', '.', '', "bad\0.pdf"] as $invalidName) {
                try {
                    $service->store('%PDF-1.4 evil', 'downloads', $invalidName);
                    $this->fail('Expected InvalidArgumentException for file name: ' . json_encode($invalidName));
                } catch (\InvalidArgumentException $e) {
                    $this->addToAssertionCount(1);
                }
            }
            $this->assertSame('ORIGINAL', file_get_contents($baseDir . '/victim.pdf'));

            foreach (['downloads/../../escaped_dir', '../escaped_dir', 'downloads\\..\\..\\escaped_dir'] as $invalidPath) {
                try {
                    $service->store('%PDF-1.4 evil', $invalidPath, 'ok.pdf');
                    $this->fail('Expected InvalidArgumentException for path: ' . $invalidPath);
                } catch (\InvalidArgumentException $e) {
                    $this->addToAssertionCount(1);
                }
            }
            $this->assertDirectoryDoesNotExist($baseDir . '/escaped_dir');

            $stored = $service->store('%PDF-1.4 ok', '/downloads/nested/', 'invoice-2026.pdf');
            $this->assertSame('invoice-2026.pdf', $stored['name']);
            $this->assertSame('%PDF-1.4 ok', file_get_contents($rootDir . '/downloads/nested/invoice-2026.pdf'));
        } finally {
            $this->removeDir($baseDir);
        }
    }

    public function testLocalStoreFollowsSymlinkedStorageDirectory(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Symlinks need elevated rights on Windows.');
        }

        $baseDir = $this->makeTempDir();
        $rootDir = $baseDir . '/releases/1';
        mkdir($rootDir, 0755, true);
        mkdir($baseDir . '/shared/storage', 0755, true);
        symlink($baseDir . '/shared/storage', $rootDir . '/storage');

        try {
            $this->localServiceRootedAt($rootDir)->store('%PDF-1.4 ok', 'storage/app/pdfs', 'a.pdf');
            $this->assertFileExists($baseDir . '/shared/storage/app/pdfs/a.pdf');
        } finally {
            $this->removeDir($baseDir);
        }
    }

    public function testS3StoreAllowsKeyPrefixesAndRejectsTraversal(): void
    {
        $fakeAws = new class {
            public array $puts = [];
            public function putObject(array $args)
            {
                $this->puts[] = $args;
                return $args;
            }
        };
        $client = new class($this->config, $fakeAws) extends \Omaralalwi\Gpdf\Clients\S3Client {
            private object $fakeAws;
            public function __construct(GpdfConfig $config, object $fakeAws)
            {
                parent::__construct($config);
                $this->fakeAws = $fakeAws;
            }
            public function initilizeClient()
            {
                return $this->fakeAws;
            }
            public function getBucket()
            {
                return 'bucket';
            }
        };
        $service = new \Omaralalwi\Gpdf\Services\S3Service($client);

        $service->store('%PDF', 'invoices', 'users/5/invoice.pdf');
        $this->assertSame('invoices/users/5/invoice.pdf', $fakeAws->puts[0]['Key']);

        foreach ([['invoices', '../other/invoice.pdf'], ['invoices/../other', 'invoice.pdf'], ['invoices', "bad\0.pdf"]] as [$path, $name]) {
            try {
                $service->store('%PDF', $path, $name);
                $this->fail('Expected InvalidArgumentException for key: ' . json_encode($path . '/' . $name));
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertCount(1, $fakeAws->puts);
    }

    public function testGenerateWithStoreSurfacesTraversalAsException(): void
    {
        $gpdf = new Gpdf($this->config);

        ob_start();
        try {
            $gpdf->generateWithStore('<p>test</p>', 'downloads/../../escaped_dir', 'ok');
            $this->fail('Expected InvalidArgumentException for traversal path');
        } catch (\InvalidArgumentException $e) {
            $this->addToAssertionCount(1);
        } finally {
            $output = ob_get_clean();
        }
        $this->assertSame('', $output);

        $this->expectException(\InvalidArgumentException::class);
        $gpdf->generateWithStore('<p>test</p>', 'downloads', '../../victim');
    }

    public function testBaseUrlPrefersConfiguredValueOverHostHeader(): void
    {
        $this->withServer(['HTTP_HOST' => 'attacker.example', 'HTTPS' => 'on'], function () {
            $this->assertSame('https://codava.example/', Helpers::getBaseAppUrl('https://codava.example'));
            $this->assertSame('https://codava.example/app/', Helpers::getBaseAppUrl(' https://codava.example/app/ '));
            $this->assertSame('https://attacker.example/', Helpers::getBaseAppUrl(null));
            $this->assertSame('https://attacker.example/', Helpers::getBaseAppUrl(''));
        });
    }

    public function testBaseUrlFallbackValidatesHostHeader(): void
    {
        foreach (['codava.example', 'codava.example:8080', '127.0.0.1:8000', '[::1]:8080', 'localhost'] as $host) {
            $this->withServer(['HTTP_HOST' => $host], function () use ($host) {
                $this->assertSame('http://' . $host . '/', Helpers::getBaseAppUrl());
            });
        }

        $this->withServer([], function () {
            $this->assertSame('http://localhost/', Helpers::getBaseAppUrl());
        });

        foreach (['evil.example/path', 'user@evil.example', 'evil.example#x', 'evil example', "evil.example\n", 'evil.example:port', '-evil.example'] as $host) {
            $this->withServer(['HTTP_HOST' => $host], function () use ($host) {
                try {
                    Helpers::getBaseAppUrl();
                    $this->fail('Expected InvalidArgumentException for host: ' . json_encode($host));
                } catch (\InvalidArgumentException $e) {
                    $this->addToAssertionCount(1);
                }
            });
        }
    }

    public function testLocalFileUrlUsesConfiguredBaseUrl(): void
    {
        $baseDir = $this->makeTempDir();
        $config = new GpdfConfig([GpdfSettingKeys::BASE_URL => 'https://codava.example']);
        $service = new class($config, $baseDir) extends LocalFileService {
            private string $root;
            public function __construct(GpdfConfig $config, string $root)
            {
                parent::__construct($config);
                $this->root = $root;
            }
            public function getRootPath()
            {
                return $this->root;
            }
        };

        try {
            $stored = $service->store('%PDF-1.4 ok', '/public/downloads/pdfs/', 'invoice.pdf');
            $this->withServer(['HTTP_HOST' => 'attacker.example'], function () use ($service, $stored) {
                $this->assertSame('https://codava.example/downloads/pdfs/invoice.pdf', $service->getFileUrl($stored));
            });
        } finally {
            $this->removeDir($baseDir);
        }
    }

    public function testStorageFactoryPassesConfigToLocalService(): void
    {
        $config = new GpdfConfig([GpdfSettingKeys::BASE_URL => 'https://codava.example']);
        $service = (new Gpdf($config))->getStorageService($config);

        $property = new \ReflectionProperty(LocalFileService::class, 'gpdfConfig');
        $property->setAccessible(true);

        $this->assertSame($config, $property->getValue($service));
    }

    private function withServer(array $server, callable $callback): void
    {
        $original = $_SERVER;
        unset($_SERVER['HTTP_HOST'], $_SERVER['HTTPS']);
        $_SERVER = array_merge($_SERVER, $server);

        try {
            $callback();
        } finally {
            $_SERVER = $original;
        }
    }

    private function localServiceRootedAt(string $root): LocalFileService
    {
        return new class($root) extends LocalFileService {
            private string $root;
            public function __construct(string $root)
            {
                $this->root = $root;
            }
            public function getRootPath()
            {
                return $this->root;
            }
        };
    }

    private function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/gpdf_test_' . uniqid('', true);
        mkdir($dir, 0755, true);

        return $dir;
    }

    private function removeDir(string $dir): void
    {
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
