# WordPress shop: all free plugins, footer form, Elementor Pro off (TAK-0598, step 2)

- Built: `--proef` and `--groot` in servertaak 0028, `ops/wpshop/update/formulier.php`, more checks in `stand.php` and `bezoek.php`.
- Tested in the sandbox with real containers and the real plugin files: trial, update, way back. Elementor Pro was a stand-in, the theme Twenty Twenty-One.
- Not tested: the real theme with the newer free Elementor, the paid plugins, a real payment. The trial on the server covers theme and paid plugins.
- Known: some 8% slower without page cache in the sandbox. The trial measures the real shop and refuses above 25%.
- Open: the owner exports the form submissions, then `--proef`, then `--groot`. Then compare the pages with screenshots from before.
