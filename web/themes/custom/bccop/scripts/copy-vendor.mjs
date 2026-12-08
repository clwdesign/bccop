// Copies prebuilt vendor JS from node_modules into js/vendor/ (committed),
// so the server needs no Node. Run via `npm run build`.
import { copyFileSync, mkdirSync } from 'node:fs';

mkdirSync('js/vendor', { recursive: true });
for (const file of ['flowbite.min.js', 'flowbite.min.js.map']) {
  copyFileSync(`node_modules/flowbite/dist/${file}`, `js/vendor/${file}`);
}
