<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

$stats = [
    'total_plants' => (int) $pdo->query('SELECT COUNT(*) FROM plants')->fetchColumn(),
    'primary_categories' => (int) $pdo->query('SELECT COUNT(*) FROM primary_categories')->fetchColumn(),
    'main_categories' => (int) $pdo->query('SELECT COUNT(*) FROM main_categories')->fetchColumn(),
    'total_images' => (int) $pdo->query('SELECT COUNT(*) FROM plant_images')->fetchColumn(),
    'saved_presets' => (int) $pdo->query('SELECT COUNT(*) FROM search_presets')->fetchColumn(),
];

$latestPlantsStmt = $pdo->query(
    'SELECT
        p.id,
        p.common_names,
        p.scientific_name,
        p.updated_at,
        pc.name AS primary_category_name,
        mc.name AS main_category_name
     FROM plants p
     JOIN primary_categories pc ON pc.id = p.primary_category_id
     JOIN main_categories mc ON mc.id = p.main_category_id
     ORDER BY p.updated_at DESC, p.id DESC
     LIMIT 8'
);
$latestPlants = $latestPlantsStmt->fetchAll();

$flash = getFlash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | Plant Dictionary</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <?php renderTopNav('dashboard'); ?>

    <main class="page-grid one-col">
        <section class="card full-span">
            <div class="card-header">
                <h2>Dashboard</h2>
                <p>Use this page to navigate quickly and monitor your plant database status.</p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endif; ?>

            <div class="dashboard-stats">
                <article class="stat-card">
                    <p>Total Plants</p>
                    <h3><?php echo e((string) $stats['total_plants']); ?></h3>
                </article>
                <article class="stat-card">
                    <p>Primary Categories</p>
                    <h3><?php echo e((string) $stats['primary_categories']); ?></h3>
                </article>
                <article class="stat-card">
                    <p>Main Categories</p>
                    <h3><?php echo e((string) $stats['main_categories']); ?></h3>
                </article>
                <article class="stat-card">
                    <p>Total Images</p>
                    <h3><?php echo e((string) $stats['total_images']); ?></h3>
                </article>
                <article class="stat-card">
                    <p>Saved Presets</p>
                    <h3><?php echo e((string) $stats['saved_presets']); ?></h3>
                </article>
            </div>
        </section>

        <section class="card full-span">
            <div class="card-header">
                <h2>Quick Actions</h2>
                <p>Split workflow across pages for easier use.</p>
            </div>

            <div class="quick-actions">
                <a class="quick-action" href="add-plant.php">
                    <h3>Add New Plant</h3>
                    <p>Open plant form to create a new entry.</p>
                </a>
                <a class="quick-action" href="dictionary.php">
                    <h3>Plant Dictionary</h3>
                    <p>Browse all plants in one dedicated dictionary view.</p>
                </a>
                <a class="quick-action" href="plants.php#list">
                    <h3>Plant Explorer</h3>
                    <p>Use advanced filters, presets, import, and export tools.</p>
                </a>
                <a class="quick-action" href="categories.php">
                    <h3>Manage Categories</h3>
                    <p>Add, update, move, or delete categories.</p>
                </a>
                <a class="quick-action" href="api/index.php">
                    <h3>REST API</h3>
                    <p>Use JSON endpoints for app/mobile integration.</p>
                </a>
            </div>

            <form method="get" action="dictionary.php" class="quick-search-form">
                <label class="field">
                    <span>Quick Search</span>
                    <input type="search" name="q" placeholder="Search by name, climate, tags, pest, soil...">
                </label>
                <button type="submit" class="btn btn-primary">Search in Plant Dictionary</button>
            </form>
        </section>

        <section class="card full-span">
            <div class="card-header">
                <h2>Recently Updated Plants</h2>
                <p>Latest records for quick edits.</p>
            </div>

            <?php if ($latestPlants === []): ?>
                <p class="empty-state">No plant records yet. Use "Add New Plant" to get started.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Common Name</th>
                                <th>Scientific Name</th>
                                <th>Category</th>
                                <th>Updated</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($latestPlants as $plant): ?>
                                <tr>
                                    <td><?php echo e((string) $plant['id']); ?></td>
                                    <td><?php echo e($plant['common_names']); ?></td>
                                    <td><em><?php echo e($plant['scientific_name']); ?></em></td>
                                    <td><?php echo e($plant['primary_category_name']); ?> / <?php echo e($plant['main_category_name']); ?></td>
                                    <td><?php echo e((string) date('d M Y', strtotime((string) $plant['updated_at']))); ?></td>
                                    <td>
                                        <a class="btn btn-primary btn-small" href="plant-view.php?id=<?php echo e((string) $plant['id']); ?>">View</a>
                                        <a class="btn btn-secondary btn-small" href="add-plant.php?edit=<?php echo e((string) $plant['id']); ?>">Edit</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
    <script src="assets/app.js"></script>
</body>
</html>
