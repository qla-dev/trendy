"""Check release command selection without running deployment commands."""
import json
import shlex
from pathlib import Path
import subprocess

source = (Path(__file__).resolve().parents[2] / 'public/redeploy.php').read_text()
selection = source[source.index('$npmCommand ='):source.index('$startedAt =')]
cases = [
    (
        {'mobile_only': '1'},
        [
            ['git', 'pull', '--ff-only', 'origin', 'main'],
            ['php', '/tmp/trendy/artisan', 'route:clear'],
            ['php', '/tmp/trendy/artisan', 'config:clear'],
            ['php', '/tmp/trendy/artisan', 'migrate', '--database=mysql', '--path=database/migrations/mysql/2026_12_21_000001_add_social_login_to_users_table.php', '--force'],
        ],
    ),
    (
        {'frontend_only': '1'},
        [
            ['git', 'pull', '--ff-only', 'origin', 'main'],
            ['npm', 'ci', '--no-audit', '--no-fund'],
            ['npm', 'run', 'production'],
            ['npm', '--prefix', 'resources/alkus', 'ci', '--no-audit', '--no-fund'],
            ['npm', '--prefix', 'resources/alkus', 'run', 'build:sara-ai'],
        ],
    ),
    (
        {'frontend_only': '1', 'ponude_only': '1', 'mobile_only': '1'},
        [
            ['git', 'pull', '--ff-only', 'origin', 'main'],
            ['npm', 'ci', '--no-audit', '--no-fund'],
            ['npm', 'run', 'production'],
            ['npm', '--prefix', 'resources/alkus', 'ci', '--no-audit', '--no-fund'],
            ['npm', '--prefix', 'resources/alkus', 'run', 'build:sara-ai'],
        ],
    ),
    (
        {'ponude_only': '1'},
        [
            ['git', 'pull', '--ff-only', 'origin', 'main'],
            ['npm', '--prefix', 'resources/ponude', 'ci', '--no-audit', '--no-fund'],
            ['npm', '--prefix', 'resources/ponude', 'run', 'build'],
        ],
    ),
    (
        {'alkus_only': '1'},
        [
            ['git', 'pull', '--ff-only', 'origin', 'main'],
            ['php', '/tmp/trendy/artisan', 'migrate', '--database=mysql', '--path=database/migrations/mysql/2026_12_15_000002_create_alkus_pantheon_invoice_notes_table.php', '--force'],
            ['npm', '--prefix', 'resources/alkus', 'ci', '--no-audit', '--no-fund'],
            ['npm', '--prefix', 'resources/alkus', 'run', 'build'],
        ],
    ),
]
for flags, expected in cases:
    setup = '$npm="npm"; $baseDir="/tmp/trendy"; $write=static function($message){}; $_GET=json_decode(' + repr(json.dumps(flags)) + ',true);'
    result = subprocess.run(['php', '-r', setup + selection + 'echo json_encode($commands);'], capture_output=True, text=True, check=True)
    commands = [step['command'] for step in json.loads(result.stdout)]
    assert [shlex.split(command) for command in commands] == expected, commands
    print('PASS:', flags)
