<?php
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$dashboardCrumb = ['label' => 'Tableau de bord', 'url' => '/'];
$pageCrumbs = [
    '/' => [$dashboardCrumb],
    '/dashboard.html' => [$dashboardCrumb],
    '/profile' => [$dashboardCrumb, ['label' => 'Mon profil']],
    '/profile/password' => [
        $dashboardCrumb,
        ['label' => 'Mon profil', 'url' => '/profile'],
        ['label' => 'Changer le mot de passe'],
    ],
    '/customers.html' => [$dashboardCrumb, ['label' => 'Clients']],
    '/customer-details.html' => [
        $dashboardCrumb,
        ['label' => 'Clients', 'url' => '/customers.html'],
        ['label' => 'Détail du client'],
    ],
    '/customer-form.html' => [
        $dashboardCrumb,
        ['label' => 'Clients', 'url' => '/customers.html'],
        ['label' => !empty($values['id']) || isset($_GET['edit']) ? 'Modifier le client' : 'Ajouter un client'],
    ],
    '/employees.html' => [$dashboardCrumb, ['label' => 'Employés']],
    '/employee-details.html' => [
        $dashboardCrumb,
        ['label' => 'Employés', 'url' => '/employees.html'],
        ['label' => 'Détail de l’employé'],
    ],
    '/products.html' => [$dashboardCrumb, ['label' => 'Produits']],
    '/product-details.html' => [
        $dashboardCrumb,
        ['label' => 'Produits', 'url' => '/products.html'],
        ['label' => 'Détail du produit'],
    ],
    '/product-form.html' => [
        $dashboardCrumb,
        ['label' => 'Produits', 'url' => '/products.html'],
        ['label' => !empty($values['id']) || isset($_GET['edit']) ? 'Modifier le produit' : 'Ajouter un produit'],
    ],
    '/order-list.html' => [$dashboardCrumb, ['label' => 'Commandes']],
    '/order-details.html' => [
        $dashboardCrumb,
        ['label' => 'Commandes', 'url' => '/order-list.html'],
        ['label' => 'Détail de la commande' . (isset($_GET['id']) ? ' #' . (int)$_GET['id'] : '')],
    ],
    '/order-form.html' => [
        $dashboardCrumb,
        ['label' => 'Commandes', 'url' => '/order-list.html'],
        ['label' => !empty($values['id']) || isset($_GET['edit']) ? 'Modifier la commande' : 'Nouvelle commande'],
    ],
];
$breadcrumbs = $pageCrumbs[$currentPath] ?? [$dashboardCrumb];
?>
<nav class="mb-3" aria-label="Fil d’Ariane">
    <ol class="breadcrumb">
        <?php foreach ($breadcrumbs as $index => $breadcrumb): ?>
            <li class="breadcrumb-item<?= $index === count($breadcrumbs) - 1 ? ' active' : '' ?>">
                <?php if (isset($breadcrumb['url'])): ?>
                    <a href="<?= htmlspecialchars($breadcrumb['url'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($breadcrumb['label'], ENT_QUOTES, 'UTF-8') ?>
                    </a>
                <?php else: ?>
                    <span aria-current="page"><?= htmlspecialchars($breadcrumb['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
