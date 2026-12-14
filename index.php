<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$route = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = appBasePath();
if ($basePath !== '' && ($route === $basePath || str_starts_with($route, $basePath . '/'))) {
    $route = substr($route, strlen($basePath)) ?: '/';
}
$route = rtrim($route, '/') ?: '/';
$pages = ['/', '/historia', '/calo', '/vestimenta', '/costumbres'];
if (!in_array($route, $pages, true)) {
    http_response_code(404);
    $route = '/404';
}

$pageTitles = [
    '/' => 'PachucoIA',
    '/historia' => 'Historia',
    '/calo' => 'El Caló',
    '/vestimenta' => 'Vestimenta',
    '/costumbres' => 'Costumbres',
    '/404' => 'Página no encontrada',
];
$title = $pageTitles[$route] ?? 'PachucoIA';
$description = 'Cultura e historia pachuco: explora el traje zoot, el caló y las costumbres, y conversa con El Bato.';

ob_start();
?>
<?php if ($route === '/'): ?>
    <section class="hero">
        <div class="container">
            <div class="hero-intro">
                <p class="eyebrow">Cultura e historia viva</p>
                <h1>Conoce a los pachucos como nunca antes</h1>
                <p class="hero-copy">Conoce a nuestro personaje pachuco en 3D y pregúntale a <strong>El Bato</strong> todo sobre la historia, el traje, el caló y las costumbres del barrio.</p>
            </div>
            <div class="hero-grid">
                <div>
                    <div id="pachuco-scene" class="scene" role="img" aria-label="Personaje pachuco en 3D">
                        <div class="scene-loading"><span class="spinner"></span><span>Descargando el personaje 3D (el archivo es grande)…</span></div>
                    </div>
                    <p class="scene-caption">Arrastra para cambiar el ángulo de la cámara · usa la rueda para acercarte</p>
                    <p id="scene-error" class="inline-error" hidden></p>
                </div>

                <section class="chat-card" aria-label="Conversación con El Bato">
                    <div class="chat-heading"><span class="status-dot"></span><div><h2>El Bato</h2><p>Inteligencia artificial dedicada a la cultura pachuco</p></div></div>
                    <div id="chat-messages" class="chat-messages" aria-live="polite">
                        <p class="message assistant">¡Órale, qué gusto verte! Soy El Bato, tu guía por el mundo pachuco. Pregúntame de la historia, del traje zoot, del caló o de los dances. ¿Por dónde empezamos?</p>
                    </div>
                    <div id="chat-error" class="chat-error" role="alert" hidden></div>
                    <div id="voice-error" class="chat-error" role="alert" hidden></div>
                    <div id="chat-topics" class="chat-topics">
                        <?php foreach ($relatedTopics as $topic): ?><button class="topic-button" type="button" data-topic="<?= h($topic['etiqueta']) ?>"><?= h($topic['etiqueta']) ?></button><?php endforeach; ?>
                    </div>
                    <form id="chat-form" class="chat-form">
                        <input id="chat-input" name="question" placeholder="Escribe tu pregunta aquí…" maxlength="500" aria-label="Pregunta para El Bato" autocomplete="off">
                        <button id="mic-button" class="icon-button" type="button" aria-label="Activar micrófono" title="Activar micrófono">🎙</button>
                        <button id="voice-toggle" class="icon-button active" type="button" aria-label="Silenciar voz" title="Silenciar voz">🔊</button>
                        <button id="chat-submit" class="submit-button" type="submit">¡Órale!</button>
                    </form>
                    <p class="chat-note">El Bato responde con información histórica verificada de este sitio.</p>
                </section>
            </div>
        </div>
    </section>

    <section class="container section-block">
        <h2 class="section-title">PachucoIA</h2>
        <div class="section-cards">
            <?php foreach ([
                ['/historia', '📅', 'Historia', 'De la frontera de los años treinta a los Zoot Suit Riots de 1943 y el renacer chicano.'],
                ['/calo', '📖', 'El Caló', 'El diccionario vivo del habla pachuca: órale, simón, carnal y muchas más.'],
                ['/vestimenta', '🎩', 'Vestimenta', 'La anatomía del zoot suit: cada pieza del traco y lo que significaba.'],
                ['/costumbres', '🎷', 'Costumbres', 'El dance, el swing, el barrio y la elegancia como forma de orgullo.'],
            ] as [$href, $icon, $label, $text]): ?>
                <a class="section-card" href="<?= h(appUrl($href)) ?>"><span class="card-icon"><?= $icon ?></span><h3><?= h($label) ?></h3><p><?= h($text) ?></p></a>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="timeline-highlight">
        <div class="container">
            <h2 class="section-title light-title">Momentos que marcaron una comunidad</h2>
            <div class="highlight-cards">
                <?php foreach (array_slice(array_values(array_filter($timeline, static fn(array $item): bool => $item['destacado'] ?? false)), 0, 2) as $milestone): ?>
                    <article class="highlight-card"><p class="eyebrow"><?= h($milestone['periodo']) ?></p><h3><?= h($milestone['titulo']) ?></h3><p><?= h($milestone['texto']) ?></p></article>
                <?php endforeach; ?>
            </div>
            <a class="gold-button" href="<?= h(appUrl('/historia')) ?>">Ver la cronología completa →</a>
        </div>
    </section>
<?php elseif ($route === '/historia'): ?>
    <section class="container content-page">
        <header class="page-heading"><h1>La historia pachuca</h1><p><?= h($introHistoria) ?></p></header>
        <ol class="timeline">
            <?php foreach ($timeline as $milestone): $featured = $milestone['destacado'] ?? false; ?>
                <li class="timeline-item"><span class="timeline-dot<?= $featured ? ' featured' : '' ?>" aria-hidden="true"></span><article class="timeline-card<?= $featured ? ' featured' : '' ?>"><p class="period"><?= h($milestone['periodo']) ?></p><h2><?= h($milestone['titulo']) ?></h2><p><?= h($milestone['texto']) ?></p></article></li>
            <?php endforeach; ?>
        </ol>
    </section>
<?php elseif ($route === '/calo'): ?>
    <section class="container content-page">
        <header class="page-heading"><h1>El Caló: la lengua del barrio</h1><p><?= h($introCalo) ?></p></header>
        <div class="glossary-tools"><label class="sr-only" for="glossary-search">Buscar palabras</label><input id="glossary-search" type="search" placeholder="Buscar palabra o significado…"><div class="category-filters" id="category-filters"><?php foreach (['Todas', 'Saludos y ánimo', 'Gente', 'Lugares', 'Cosas', 'Expresiones'] as $category): ?><button type="button" class="filter-button<?= $category === 'Todas' ? ' selected' : '' ?>" data-category="<?= h($category) ?>"><?= h($category) ?></button><?php endforeach; ?></div></div>
        <div id="glossary-grid" class="glossary-grid">
            <?php foreach ($glossary as $entry): ?><article class="glossary-card" data-category="<?= h($entry['categoria']) ?>" data-search="<?= h(mb_strtolower($entry['palabra'] . ' ' . $entry['significado'] . ' ' . $entry['ejemplo'])) ?>"><span class="category-label"><?= h($entry['categoria']) ?></span><h2><?= h($entry['palabra']) ?></h2><p><?= h($entry['significado']) ?></p><p class="example"><?= h($entry['ejemplo']) ?></p></article><?php endforeach; ?>
        </div>
    </section>
<?php elseif ($route === '/vestimenta'): ?>
    <section class="container content-page">
        <header class="page-heading"><h1>El traco: anatomía del zoot suit</h1><p><?= h($introVestimenta) ?></p></header>
        <div class="clothes-grid">
            <?php foreach ($clothes as $index => $item): ?><article class="clothes-card"><span class="clothes-number" aria-hidden="true"><?= $index + 1 ?></span><h2><?= h($item['pieza']) ?></h2><p><?= h($item['descripcion']) ?></p><p class="meaning"><?= h($item['significado']) ?></p></article><?php endforeach; ?>
            <article class="clothes-card pachuca-card"><h2><?= h($pachuca['pieza']) ?></h2><p><?= h($pachuca['descripcion']) ?></p><p class="meaning"><?= h($pachuca['significado']) ?></p></article>
        </div>
    </section>
<?php elseif ($route === '/costumbres'): ?>
    <section class="container content-page">
        <header class="page-heading"><h1>Costumbres del mundo pachuco</h1><p><?= h($introCostumbres) ?></p></header>
        <div class="customs-grid"><?php foreach ($customs as $custom): ?><article class="custom-card"><span class="card-icon"><?= $custom['icono'] ?></span><h2><?= h($custom['titulo']) ?></h2><p><?= h($custom['texto']) ?></p></article><?php endforeach; ?></div>
    </section>
<?php else: ?>
    <section class="container content-page page-heading"><h1>No encontramos esa página</h1><p>La dirección no existe o pudo haber cambiado.</p><a class="gold-button" href="<?= h(appUrl('/')) ?>">Volver al inicio</a></section>
<?php endif; ?>
<?php
$content = ob_get_clean();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= h($description) ?>">
    <meta name="csrf-token" content="<?= h((string) $_SESSION['csrf_token']) ?>">
    <meta name="app-base-path" content="<?= h($basePath) ?>">
    <meta name="theme-color" content="#4a1c1c">
    <title><?= h($title) ?> — PachucoIA</title>
    <link rel="stylesheet" href="<?= h(appUrl('/assets/style.css')) ?>">
</head>
<body style="--plaza-image: url('<?= h(appUrl('/assets/plaza-pachuco.png')) ?>')">
<div class="site-shell">
    <header class="site-header"><div class="container header-inner">
        <a class="brand" href="<?= h(appUrl('/')) ?>">✦ PACHUCOIA ✦</a>
        <button id="menu-toggle" class="menu-toggle" type="button" aria-expanded="false" aria-label="Abrir menú">☰</button>
        <nav id="site-nav" class="site-nav" aria-label="Secciones">
            <?php foreach ([['/', 'Inicio'], ['/historia', 'Historia'], ['/calo', 'El Caló'], ['/vestimenta', 'Vestimenta'], ['/costumbres', 'Costumbres']] as [$href, $label]): ?>
                <a class="<?= $route === $href || ($href !== '/' && str_starts_with($route, $href)) ? 'active' : '' ?>" href="<?= h(appUrl($href)) ?>"><?= h($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </div></header>
    <main class="site-main"><?= $content ?></main>
    <footer class="site-footer"><p>PachucoIA — difusión cultural pachuco con personaje 3D e inteligencia artificial.</p><p>Proyecto en desarrollo · Historia, vestimenta, lenguaje y costumbres de los pachucos</p></footer>
</div>
<script type="importmap">{"imports":{"three":"https://cdn.jsdelivr.net/npm/three@0.169.0/build/three.module.js","three/addons/":"https://cdn.jsdelivr.net/npm/three@0.169.0/examples/jsm/"}}</script>
<script type="module" src="<?= h(appUrl('/assets/app.js')) ?>"></script>
</body>
</html>
