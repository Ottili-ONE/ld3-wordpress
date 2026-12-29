// Starts a throwaway WordPress (WordPress Playground: PHP in WebAssembly, SQLite) with this plugin and the third-party
// plugins its bridges support.
//
//   node tests/e2e/server.mjs                 downloads the third-party plugins from wordpress.org
//   LD3_E2E_PLUGINS=/dir node tests/e2e/...   uses /dir/<slug>/<slug> instead of downloading
//   PORT=24870 WP=latest PHP=8.3              what to start
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../..');
const port = process.env.PORT ?? '24870';
const local = process.env.LD3_E2E_PLUGINS;
const slugs = ['wordpress-seo', 'seo-by-rank-math', 'all-in-one-seo-pack', 'wp-seopress', 'autodescription', 'the-events-calendar', 'siteorigin-panels', 'so-widgets-bundle'];

const cli = process.env.LD3_E2E_CLI ?? join(here, 'node_modules', '@wp-playground', 'cli', 'wp-playground.js');
if (!existsSync(cli)) throw new Error(`WordPress Playground CLI not found: ${cli}`);
const blueprint = {
  steps: [
    ...(local ? [] : slugs.map((slug) => ({ step: 'installPlugin', pluginData: { resource: 'wordpress.org/plugins', slug }, options: { activate: false } }))),
    { step: 'activatePlugin', pluginPath: 'ld3-wordpress/ld3-wordpress.php' },
    { step: 'runPHP', code: "<?php require '/wordpress/wp-load.php'; update_option('blogname','Müller & Söhne'); $GLOBALS['wp_rewrite']->set_permalink_structure('/%postname%/'); flush_rewrite_rules();" },
  ],
};
const file = join(mkdtempSync(join(tmpdir(), 'ld3-e2e-')), 'blueprint.json');
writeFileSync(file, JSON.stringify(blueprint));

const mounts = [
  [root, '/wordpress/wp-content/plugins/ld3-wordpress'],
  [join(here, 'mu-plugin.php'), '/wordpress/wp-content/mu-plugins/ld3-e2e.php'],
  ...(local ? slugs.filter((slug) => existsSync(join(local, slug, slug))).map((slug) => [join(local, slug, slug), `/wordpress/wp-content/plugins/${slug}`]) : []),
];
const args = [cli, 'server', '--port', port, '--workers', process.env.WORKERS ?? '3', '--wp', process.env.WP ?? 'latest', '--php', process.env.PHP ?? '8.3', '--blueprint', file,
  '--define-bool', 'LD3_E2E', 'true', '--define-bool', 'AUTOMATIC_UPDATER_DISABLED', 'true', '--define-bool', 'WP_DEBUG', 'true', '--define-bool', 'WP_DEBUG_LOG', 'true', '--define-bool', 'WP_DEBUG_DISPLAY', 'false',
  ...mounts.flatMap(([from, to]) => ['--mount-dir', from, to])];
spawn(process.execPath, args, { stdio: 'inherit' }).on('exit', (code) => process.exit(code ?? 1));
