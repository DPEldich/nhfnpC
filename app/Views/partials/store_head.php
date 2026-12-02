<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <script>try{document.documentElement.dataset.bsTheme=localStorage.getItem('nhfnpc-theme')||(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light')}catch{}</script>
    <link rel="icon" href="<?= e(asset('assets/icons/chip.svg')) ?>" type="image/svg+xml">
    <?php foreach (array_merge(['vendor/bootstrap/bootstrap.min.css', 'css/tokens.css', 'css/custom.css', 'css/print.css'], $pageStyles ?? []) as $css): ?>
        <link rel="stylesheet" href="<?= e(asset('assets/' . $css)) ?>">
    <?php endforeach; ?>
</head>
