<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

$plantId = (int) ($_GET['id'] ?? $_POST['plant_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '');
    if (!$csrfValid) {
        setFlash('error', 'Session expired. Please retry.');
        header('Location: plant-view.php?id=' . $plantId);
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));
    $imageId = (int) ($_POST['image_id'] ?? 0);

    if ($plantId > 0 && $imageId > 0) {
        $imageStmt = $pdo->prepare('SELECT id, plant_id, image_path, image_type, sort_order FROM plant_images WHERE id = :id AND plant_id = :plant_id');
        $imageStmt->execute([
            'id' => $imageId,
            'plant_id' => $plantId,
        ]);
        $image = $imageStmt->fetch();

        if (!$image) {
            setFlash('error', 'Image not found for this plant.');
            header('Location: plant-view.php?id=' . $plantId);
            exit;
        }

        if ($action === 'image_set_cover') {
            $pdo->beginTransaction();
            $resetStmt = $pdo->prepare('UPDATE plant_images SET is_cover = 0 WHERE plant_id = :plant_id');
            $resetStmt->execute(['plant_id' => $plantId]);

            $coverStmt = $pdo->prepare('UPDATE plant_images SET is_cover = 1 WHERE id = :id AND plant_id = :plant_id');
            $coverStmt->execute([
                'id' => $imageId,
                'plant_id' => $plantId,
            ]);
            $pdo->commit();

            setFlash('success', 'Cover image updated.');
            header('Location: plant-view.php?id=' . $plantId);
            exit;
        }

        if ($action === 'image_delete') {
            $pdo->beginTransaction();
            $deleteStmt = $pdo->prepare('DELETE FROM plant_images WHERE id = :id AND plant_id = :plant_id');
            $deleteStmt->execute([
                'id' => $imageId,
                'plant_id' => $plantId,
            ]);
            normalizePlantImageSort($pdo, $plantId);
            ensurePlantImageCover($pdo, $plantId);
            $pdo->commit();

            if ($image['image_type'] === 'upload') {
                $fullPath = __DIR__ . '/' . (string) $image['image_path'];
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }

            setFlash('success', 'Image deleted.');
            header('Location: plant-view.php?id=' . $plantId);
            exit;
        }

        if ($action === 'image_move_up' || $action === 'image_move_down') {
            $orderedStmt = $pdo->prepare('SELECT id FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
            $orderedStmt->execute(['plant_id' => $plantId]);
            $orderedIds = array_map('intval', $orderedStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

            $currentIndex = array_search($imageId, $orderedIds, true);
            if ($currentIndex !== false) {
                $targetIndex = $action === 'image_move_up' ? $currentIndex - 1 : $currentIndex + 1;
                if ($targetIndex >= 0 && $targetIndex < count($orderedIds)) {
                    [$orderedIds[$currentIndex], $orderedIds[$targetIndex]] = [$orderedIds[$targetIndex], $orderedIds[$currentIndex]];

                    $pdo->beginTransaction();
                    $updateStmt = $pdo->prepare('UPDATE plant_images SET sort_order = :sort_order WHERE id = :id AND plant_id = :plant_id');
                    foreach ($orderedIds as $index => $idValue) {
                        $updateStmt->execute([
                            'sort_order' => $index + 1,
                            'id' => $idValue,
                            'plant_id' => $plantId,
                        ]);
                    }
                    ensurePlantImageCover($pdo, $plantId);
                    $pdo->commit();
                    setFlash('success', 'Image order updated.');
                }
            }

            header('Location: plant-view.php?id=' . $plantId);
            exit;
        }
    }
}

$plant = null;
$images = [];
$quality = null;

if ($plantId > 0) {
    $plantStmt = $pdo->prepare(
        'SELECT
            p.*,
            pc.name AS primary_category_name,
            mc.name AS main_category_name,
            (
                SELECT COUNT(*)
                FROM plant_images pi
                WHERE pi.plant_id = p.id
            ) AS image_count
         FROM plants p
         JOIN primary_categories pc ON pc.id = p.primary_category_id
         JOIN main_categories mc ON mc.id = p.main_category_id
         WHERE p.id = :id'
    );
    $plantStmt->execute(['id' => $plantId]);
    $plant = $plantStmt->fetch();

    if ($plant) {
        $imagesStmt = $pdo->prepare('SELECT id, image_path, image_type, is_cover, sort_order FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
        $imagesStmt->execute(['plant_id' => $plantId]);
        $images = $imagesStmt->fetchAll();

        $quality = calculatePlantCompleteness($plant, (int) $plant['image_count']);
    }
}

function detailValue(?string $value): string
{
    if ($value === null || trim($value) === '') {
        return '-';
    }

    return trim($value);
}

$flash = getFlash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Plant Detail | Plant Dictionary</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <?php renderTopNav('plants'); ?>

    <main class="page-grid one-col">
        <?php if ($flash): ?>
            <section class="card full-span">
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            </section>
        <?php endif; ?>

        <?php if (!$plant): ?>
            <section class="card full-span">
                <div class="card-header">
                    <h2>Plant Not Found</h2>
                    <p>The requested plant detail page is not available.</p>
                </div>
                <div class="form-actions">
                    <a class="btn btn-secondary" href="plants.php#list">Back to Plant Explorer</a>
                </div>
            </section>
        <?php else: ?>
            <?php
                $temperatureRange = '-';
                if ($plant['temperature_min_c'] !== null || $plant['temperature_max_c'] !== null) {
                    $temperatureRange = sprintf('%s to %s C', (string) ($plant['temperature_min_c'] ?? '-'), (string) ($plant['temperature_max_c'] ?? '-'));
                }

                $detailRows = [
                    ['Common Name(s)', detailValue($plant['common_names'])],
                    ['Scientific Name', detailValue($plant['scientific_name'])],
                    ['Primary Category', detailValue($plant['primary_category_name'])],
                    ['Main Category', detailValue($plant['main_category_name'])],
                    ['Plant Type', detailValue($plant['plant_type'])],
                    ['Leaf Retention Type', detailValue($plant['leaf_retention_type'])],
                    ['Growth Habit', detailValue($plant['growth_habit'])],
                    ['Growth Rate', detailValue($plant['growth_rate'])],
                    ['Mature Height (m)', $plant['mature_height_m'] !== null ? (string) $plant['mature_height_m'] : '-'],
                    ['Mature Spread (m)', $plant['mature_spread_m'] !== null ? (string) $plant['mature_spread_m'] : '-'],
                    ['Canopy Shape', detailValue($plant['canopy_shape'])],
                    ['Foliage Details', detailValue($plant['foliage_details'])],
                    ['Native Region', detailValue($plant['native_region'])],
                    ['Climatic Zone', detailValue($plant['climatic_zone'])],
                    ['Climatic Adaptability', detailValue($plant['climatic_adaptability'])],
                    ['Sunlight Requirement', detailValue($plant['sunlight_requirement'])],
                    ['Temperature Tolerance', $temperatureRange],
                    ['Water Requirement', detailValue($plant['water_requirement'])],
                    ['Wind Requirement', detailValue($plant['wind_requirement'])],
                    ['Soil Type', detailValue($plant['soil_type'])],
                    ['Primary Uses', detailValue($plant['primary_uses'])],
                    ['Planting Months', detailValue($plant['planting_months'])],
                    ['Transplant Sensitivity', detailValue($plant['transplant_sensitivity'])],
                    ['Common Pest & Disease', detailValue($plant['common_pest_disease'])],
                    ['Training & Pruning Frequency', detailValue($plant['training_pruning_frequency'])],
                    ['Fertilizer Schedule', detailValue($plant['fertilizer_schedule'])],
                    ['Special Tags', detailValue($plant['special_tags'])],
                    ['Description', detailValue($plant['description'])],
                    ['Created At', date('d M Y, h:i A', strtotime((string) $plant['created_at']))],
                    ['Updated At', date('d M Y, h:i A', strtotime((string) $plant['updated_at']))],
                ];
            ?>

            <section class="card full-span">
                <div class="detail-header">
                    <div>
                        <h2><?php echo e($plant['common_names']); ?></h2>
                        <p><em><?php echo e($plant['scientific_name']); ?></em></p>
                        <p class="meta"><?php echo e($plant['primary_category_name']); ?> / <?php echo e($plant['main_category_name']); ?></p>
                    </div>
                    <div class="detail-actions">
                        <span class="quality-badge <?php echo 'quality-' . e((string) ($quality['status'] ?? 'warn')); ?>">Data <?php echo e((string) ($quality['score'] ?? 0)); ?>%</span>
                        <a class="btn btn-primary" href="add-plant.php?edit=<?php echo e((string) $plant['id']); ?>">Edit Plant</a>
                        <a class="btn btn-secondary" href="plants.php#list">Back to Explorer</a>
                    </div>
                </div>
                <?php if (is_array($quality) && $quality['status'] !== 'good'): ?>
                    <p class="warning-text">Missing fields: <?php echo e(implode(', ', $quality['missing'])); ?></p>
                <?php endif; ?>
            </section>

            <section class="card full-span">
                <div class="card-header">
                    <h2>Plant Images (<?php echo e((string) count($images)); ?>)</h2>
                    <p>Set cover, reorder, and delete individual images. Click image to open full size.</p>
                </div>

                <?php if ($images === []): ?>
                    <p class="empty-state">No images available for this plant.</p>
                <?php else: ?>
                    <div class="plant-gallery">
                        <?php foreach ($images as $index => $image): ?>
                            <div class="gallery-card <?php echo (int) $image['is_cover'] === 1 ? 'gallery-cover' : ''; ?>">
                                <a class="gallery-item" href="<?php echo e($image['image_path']); ?>" target="_blank" rel="noopener noreferrer">
                                    <img src="<?php echo e($image['image_path']); ?>" alt="Plant image">
                                </a>
                                <div class="gallery-meta">
                                    <span><?php echo (int) $image['is_cover'] === 1 ? 'Cover Image' : 'Order ' . e((string) $image['sort_order']); ?></span>
                                    <span><?php echo e(strtoupper((string) $image['image_type'])); ?></span>
                                </div>
                                <div class="gallery-actions">
                                    <?php if ((int) $image['is_cover'] !== 1): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="image_set_cover">
                                            <input type="hidden" name="plant_id" value="<?php echo e((string) $plantId); ?>">
                                            <input type="hidden" name="image_id" value="<?php echo e((string) $image['id']); ?>">
                                            <button type="submit" class="btn btn-secondary btn-small">Set Cover</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($index > 0): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="image_move_up">
                                            <input type="hidden" name="plant_id" value="<?php echo e((string) $plantId); ?>">
                                            <input type="hidden" name="image_id" value="<?php echo e((string) $image['id']); ?>">
                                            <button type="submit" class="btn btn-secondary btn-small">Move Up</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($index < count($images) - 1): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="image_move_down">
                                            <input type="hidden" name="plant_id" value="<?php echo e((string) $plantId); ?>">
                                            <input type="hidden" name="image_id" value="<?php echo e((string) $image['id']); ?>">
                                            <button type="submit" class="btn btn-secondary btn-small">Move Down</button>
                                        </form>
                                    <?php endif; ?>

                                    <form method="post" onsubmit="return confirm('Delete this image?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                        <input type="hidden" name="action" value="image_delete">
                                        <input type="hidden" name="plant_id" value="<?php echo e((string) $plantId); ?>">
                                        <input type="hidden" name="image_id" value="<?php echo e((string) $image['id']); ?>">
                                        <button type="submit" class="btn btn-danger btn-small">Delete</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="card full-span">
                <div class="card-header">
                    <h2>Complete Plant Details</h2>
                    <p>All saved fields for this plant record.</p>
                </div>

                <dl class="plant-detail-grid">
                    <?php foreach ($detailRows as $row): ?>
                        <div class="plant-detail-row">
                            <dt><?php echo e($row[0]); ?></dt>
                            <dd><?php echo nl2br(e($row[1])); ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        <?php endif; ?>
    </main>
    <script src="assets/app.js"></script>
</body>
</html>
