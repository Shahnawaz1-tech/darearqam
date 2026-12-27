import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from 'vite-plus/test';

const root = join(process.cwd(), 'resources/js');

/**
 * useSave() clears its busy state in onFinish. A page that spreads its options and
 * then sets its own onFinish leaves every button grey until the page is opened again.
 */
test('no page replaces the step that ends saving', () => {
    const wrong = readdirSync(root, { recursive: true, encoding: 'utf8' })
        .filter((file) => file.endsWith('.tsx'))
        .filter((file) =>
            /\.\.\.options\((?:[^{}]|\{[^{}]*\})*?\),\s*(?:\w+: [^\n]+,\s*)*onFinish:/.test(
                readFileSync(join(root, file), 'utf8'),
            ),
        );

    expect(wrong).toEqual([]);
});
