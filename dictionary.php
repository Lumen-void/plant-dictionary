<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = (int) ($_GET['per_page'] ?? 24);
$allowedPerPage = [24, 48, 96];

if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 24;
}

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(p.common_names LIKE :q_common
        OR p.scientific_name LIKE :q_scientific
        OR p.special_tags LIKE :q_tags
        OR p.plant_type LIKE :q_type
        OR p.climatic_zone LIKE :q_climate
        OR p.sunlight_requirement LIKE :q_sunlight
        OR pc.name LIKE :q_primary
        OR mc.name LIKE :q_main)';
    $searchTerm = '%' . $q . '%';
    $params['q_common'] = $searchTerm;
    $params['q_scientific'] = $searchTerm;
    $params['q_tags'] = $searchTerm;
    $params['q_type'] = $searchTerm;
    $params['q_climate'] = $searchTerm;
    $params['q_sunlight'] = $searchTerm;
    $params['q_primary'] = $searchTerm;
    $params['q_main'] = $searchTerm;
}

$whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

$countSql = 'SELECT COUNT(*)
             FROM plants p
             JOIN primary_categories pc ON pc.id = p.primary_category_id
             JOIN main_categories mc ON mc.id = p.main_category_id' . $whereSql;
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listSql = 'SELECT
    p.id,
    p.common_names,
    p.scientific_name,
    p.plant_type,
    p.climatic_zone,
    p.sunlight_requirement,
    p.special_tags,
    p.updated_at,
    pc.name AS primary_category_name,
    mc.name AS main_category_name,
    (
        SELECT image_path
        FROM plant_images pi
        WHERE pi.plant_id = p.id
        ORDER BY pi.is_cover DESC, pi.sort_order ASC, pi.id ASC
        LIMIT 1
    ) AS thumbnail
FROM plants p
JOIN primary_categories pc ON pc.id = p.primary_category_id
JOIN main_categories mc ON mc.id = p.main_category_id' .
$whereSql .
' ORDER BY p.common_names ASC, p.scientific_name ASC
  LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;

$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$plants = $listStmt->fetchAll();

$activeFilters = $q !== '';
$baseQuery = [
    'q' => $q,
    'per_page' => $perPage,
    'page' => $page,
];

$queryBuilder = static function (array $overrides) use ($baseQuery): string {
    $query = array_merge($baseQuery, $overrides);

    if (trim((string) ($query['q'] ?? '')) === '') {
        unset($query['q']);
    }

    if ((int) ($query['per_page'] ?? 24) === 24) {
        unset($query['per_page']);
    }

    if ((int) ($query['page'] ?? 1) <= 1) {
        unset($query['page']);
    }

    return http_build_query($query);
};

$flash = getFlash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plant Dictionary | Plant Dictionary</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <?php renderTopNav('dictionary'); ?>

    <main class="page-grid one-col">
        <section class="card full-span" id="dictionary">
            <div class="card-header">
                <h2>Plant Dictionary</h2>
                <p>
                    <?php echo e((string) $totalRows); ?> plant(s)
                    <?php echo $activeFilters ? ' shown for current filters.' : ' in your database.'; ?>
                </p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endif; ?>

            <div class="form-actions section-toolbar">
                <a class="btn btn-secondary btn-small" href="plants.php#list">Open Plant Explorer</a>
                <a class="btn btn-primary btn-small" href="add-plant.php">Add New Plant</a>
            </div>

            <form method="get" class="search-form">
                <div class="grid grid-2">
                    <label class="field">
                        <span>Search</span>
                        <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Common name, scientific name, category, tags...">
                    </label>

                    <label class="field">
                        <span>Per Page</span>
                        <select name="per_page">
                            <?php foreach ($allowedPerPage as $count): ?>
                                <option value="<?php echo e((string) $count); ?>" <?php echo $perPage === $count ? 'selected' : ''; ?>>
                                    <?php echo e((string) $count); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <input type="hidden" name="page" value="1">

                <div class="search-actions">
                    <button type="submit" class="btn btn-primary">Search</button>
                    <a class="btn btn-secondary" href="dictionary.php">Clear</a>
                </div>
            </form>

            <?php if ($plants === []): ?>
                <p class="empty-state">No plants found in dictionary for current filters.</p>
            <?php else: ?>
                <div class="records-grid">
                    <?php foreach ($plants as $plant): ?>
                        <?php
                            $thumbnail = $plant['thumbnail'];
                            $thumbnailSrc = null;
                            if (is_string($thumbnail) && trim($thumbnail) !== '') {
                                $thumbnailSrc = e($thumbnail);
                            }
                        ?>
                        <article class="record-card">
                            <?php if ($thumbnailSrc): ?>
                                <img src="<?php echo $thumbnailSrc; ?>" alt="<?php echo e($plant['common_names']); ?>">
                            <?php else: ?>
                                <div class="record-placeholder">No Image</div>
                            <?php endif; ?>

                            <div class="record-content">
                                <h3><?php echo e($plant['common_names']); ?></h3>
                                <p class="scientific"><em><?php echo e($plant['scientific_name']); ?></em></p>
                                <p class="meta"><?php echo e($plant['primary_category_name']); ?> / <?php echo e($plant['main_category_name']); ?></p>
                                <p class="meta">Type: <?php echo e((string) ($plant['plant_type'] ?: '-')); ?></p>
                                <p class="meta">Climate: <?php echo e((string) ($plant['climatic_zone'] ?: '-')); ?> | Sunlight: <?php echo e((string) ($plant['sunlight_requirement'] ?: '-')); ?></p>
                                <?php if (!empty($plant['special_tags'])): ?>
                                    <p class="tags"><?php echo e($plant['special_tags']); ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="record-actions">
                                <a class="btn btn-primary btn-small" href="plant-view.php?id=<?php echo e((string) $plant['id']); ?>">View Details</a>
                                <a class="btn btn-secondary btn-small" href="add-plant.php?edit=<?php echo e((string) $plant['id']); ?>">Edit</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="pagination-wrap">
                    <span>Page <?php echo e((string) $page); ?> of <?php echo e((string) $totalPages); ?></span>
                    <div class="pagination-links">
                        <?php if ($page > 1): ?>
                            <a class="btn btn-secondary btn-small" href="dictionary.php?<?php echo e($queryBuilder(['page' => $page - 1])); ?>">Previous</a>
                        <?php endif; ?>

                        <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <a class="btn <?php echo $p === $page ? 'btn-primary' : 'btn-secondary'; ?> btn-small" href="dictionary.php?<?php echo e($queryBuilder(['page' => $p])); ?>">
                                <?php echo e((string) $p); ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a class="btn btn-secondary btn-small" href="dictionary.php?<?php echo e($queryBuilder(['page' => $page + 1])); ?>">Next</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script src="assets/app.js"></script>
</body>
</html>
