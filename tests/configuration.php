<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';

function expectValue(?string $expected, ?string $actual, string $case): void
{
    if ($expected !== $actual) {
        throw new RuntimeException("Configuration regression: {$case}");
    }
}

$path = tempnam(sys_get_temp_dir(), 'rigmarket-env-');

try {
    file_put_contents($path, <<<'ENV'
# Local configuration
RIGMARKET_TEST_OVERRIDE=from-file
RIGMARKET_TEST_BLANK=from-file
RIGMARKET_TEST_PASSWORD="  fake#value=more'  "
RIGMARKET_TEST_EMPTY=
RIGMARKET_TEST_COMMENT=fake#fragment # descriptive comment
ENV);
    putenv('RIGMARKET_TEST_OVERRIDE=from-process');
    putenv('RIGMARKET_TEST_BLANK=');
    $environment = new Environment($path);

    expectValue('from-process', $environment->get('RIGMARKET_TEST_OVERRIDE'), 'process overrides local file');
    expectValue(null, $environment->get('RIGMARKET_TEST_BLANK'), 'blank process setting overrides local file');
    expectValue("  fake#value=more'  ", $environment->get('RIGMARKET_TEST_PASSWORD'), 'quoted password preserves literal characters');
    expectValue('fake#fragment', $environment->get('RIGMARKET_TEST_COMMENT'), 'inline comments preserve URL fragments');
    expectValue(null, $environment->get('RIGMARKET_TEST_EMPTY'), 'blank local setting is absent');
    expectValue(null, $environment->get('RIGMARKET_TEST_UNKNOWN'), 'unknown setting is absent');
    expectValue(null, (new Environment($path . '.missing'))->get('RIGMARKET_TEST_UNKNOWN'), 'local file is optional');
    expectValue(null, getenv('RIGMARKET_TEST_PASSWORD') ?: null, 'local values are not exported');
} finally {
    unlink($path);
}

echo "Configuration checks passed.\n";
