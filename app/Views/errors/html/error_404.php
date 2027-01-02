<?php
// Kept free of the layout and the database, so it also works when those are the problem.
helper('slug');
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>পাতাটি পাওয়া যায়নি - বারিন্দ পোস্ট</title>
    <link rel="icon" type="image/x-icon" href="<?= asset_url('favicon.ico') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;600&family=Noto+Serif+Bengali:wght@700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f7f5f0; color: #1c1c1a; font-family: 'Noto Sans Bengali', system-ui, sans-serif; line-height: 1.7; }
        header { border-bottom: 2px solid #1c1c1a; }
        header a { display: flex; align-items: center; gap: 0.8rem; max-width: 40rem; margin: 0 auto; padding: 0.9rem 1rem; color: inherit; text-decoration: none; font: 700 1.6rem 'Noto Serif Bengali', serif; }
        header img { width: 50px; height: 50px; }
        main { max-width: 40rem; margin: 0 auto; padding: 2.5rem 1rem; }
        .code { margin: 0; color: #0f5c63; font-weight: 600; }
        h1 { margin: 0.2rem 0 0.8rem; font: 700 2rem/1.35 'Noto Serif Bengali', serif; }
        form { display: flex; margin: 1.5rem 0; }
        input { flex: 1; min-width: 0; padding: 0.7rem 0.8rem; border: 1px solid #c9c4b7; border-right: 0; background: #fff; color: inherit; font: inherit; }
        button { padding: 0 1.2rem; border: 0; background: #0f5c63; color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
        .links a { display: inline-block; margin: 0 1.2rem 0 0; padding: 0.6rem 0; color: #0f5c63; font-weight: 600; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; color: #5b6169; }
    </style>
</head>
<body>
    <header><a href="/"><img src="<?= asset_url('logo.png') ?>" alt="">বারিন্দ পোস্ট</a></header>
    <main>
        <p class="code">৪০৪</p>
        <h1>পাতাটি পাওয়া যায়নি</h1>
        <p>লিংকটি ভুল হতে পারে, অথবা খবরটি সরিয়ে নেওয়া হয়েছে। শিরোনামের কোনো শব্দ লিখে খুঁজে দেখুন।</p>
        <form method="get" action="/search" role="search">
            <input type="search" name="q" placeholder="সংবাদ খুঁজুন…" aria-label="সংবাদ খুঁজুন">
            <button type="submit">খুঁজুন</button>
        </form>
        <p class="links"><a href="/">প্রচ্ছদ</a><a href="/section/national">সারাদেশ</a><a href="/contact">যোগাযোগ</a></p>
        <?php if (ENVIRONMENT !== 'production' && isset($message)): ?>
            <pre><?= esc($message) ?></pre>
        <?php endif; ?>
    </main>
</body>
</html>
