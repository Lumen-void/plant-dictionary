<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

[$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup, $mainCategoriesByPrimary] = loadCategoryData($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '');
    if (!$csrfValid) {
        setFlash('error', 'Session expired. Please retry.');
        header('Location: categories.php');
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'category_primary_add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            setFlash('error', 'Primary category name is required.');
            header('Location: categories.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO primary_categories (name) VALUES (:name)');
            $stmt->execute(['name' => $name]);
            setFlash('success', 'Primary category added.');
        } catch (Throwable $e) {
            setFlash('error', 'Could not add primary category. It may already exist.');
        }

        header('Location: categories.php');
        exit;
    }

    if ($action === 'category_primary_update') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));

        if ($categoryId <= 0 || $name === '') {
            setFlash('error', 'Primary category update requires valid ID and name.');
            header('Location: categories.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare('UPDATE primary_categories SET name = :name WHERE id = :id');
            $stmt->execute([
                'name' => $name,
                'id' => $categoryId,
            ]);
            setFlash('success', 'Primary category updated.');
        } catch (Throwable $e) {
            setFlash('error', 'Could not update primary category.');
        }

        header('Location: categories.php');
        exit;
    }

    if ($action === 'category_primary_delete') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        if ($categoryId <= 0) {
            setFlash('error', 'Invalid primary category selected.');
            header('Location: categories.php');
            exit;
        }

        $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM plants WHERE primary_category_id = :primary_id');
        $usageStmt->execute(['primary_id' => $categoryId]);
        $usageCount = (int) $usageStmt->fetchColumn();

        if ($usageCount > 0) {
            setFlash('error', 'Cannot delete this primary category because plants are linked to it.');
            header('Location: categories.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare('DELETE FROM primary_categories WHERE id = :id');
            $stmt->execute(['id' => $categoryId]);

            if ($stmt->rowCount() === 0) {
                setFlash('error', 'Primary category not found.');
            } else {
                setFlash('success', 'Primary category deleted.');
            }
        } catch (Throwable $e) {
            setFlash('error', 'Could not delete primary category.');
        }

        header('Location: categories.php');
        exit;
    }

    if ($action === 'category_main_add') {
        $primaryId = (int) ($_POST['primary_category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));

        if (!in_array($primaryId, $primaryCategoryIds, true) || $name === '') {
            setFlash('error', 'Main category add requires valid primary category and name.');
            header('Location: categories.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare('INSERT INTO main_categories (primary_category_id, name) VALUES (:primary_category_id, :name)');
            $stmt->execute([
                'primary_category_id' => $primaryId,
                'name' => $name,
            ]);
            setFlash('success', 'Main category added.');
        } catch (Throwable $e) {
            setFlash('error', 'Could not add main category. It may already exist for that primary category.');
        }

        header('Location: categories.php');
        exit;
    }

    if ($action === 'category_main_update') {
        $mainId = (int) ($_POST['main_category_id'] ?? 0);
        $primaryId = (int) ($_POST['primary_category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));

        if ($mainId <= 0 || !in_array($primaryId, $primaryCategoryIds, true) || $name === '') {
            setFlash('error', 'Main category update requires valid values.');
            header('Location: categories.php');
            exit;
        }

        try {
            $pdo->beginTransaction();

            $updateStmt = $pdo->prepare(
                'UPDATE main_categories
                 SET primary_category_id = :primary_category_id,
                     name = :name
                 WHERE id = :id'
            );
            $updateStmt->execute([
                'primary_category_id' => $primaryId,
                'name' => $name,
                'id' => $mainId,
            ]);

            $syncPlantsStmt = $pdo->prepare(
                'UPDATE plants
                 SET primary_category_id = :primary_category_id
                 WHERE main_category_id = :main_category_id'
            );
            $syncPlantsStmt->execute([
                'primary_category_id' => $primaryId,
                'main_category_id' => $mainId,
            ]);

            $pdo->commit();
            setFlash('success', 'Main category updated. Related plants were synced.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Could not update main category.');
        }

        header('Location: categories.php');
        exit;
    }

    if ($action === 'category_main_delete') {
        $mainId = (int) ($_POST['main_category_id'] ?? 0);

        if ($mainId <= 0) {
            setFlash('error', 'Invalid main category selected.');
            header('Location: categories.php');
            exit;
        }

        $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM plants WHERE main_category_id = :main_id');
        $usageStmt->execute(['main_id' => $mainId]);
        $usageCount = (int) $usageStmt->fetchColumn();

        if ($usageCount > 0) {
            setFlash('error', 'Cannot delete this main category because plants are linked to it.');
            header('Location: categories.php');
            exit;
        }

        try {
            $stmt = $pdo->prepare('DELETE FROM main_categories WHERE id = :id');
            $stmt->execute(['id' => $mainId]);

            if ($stmt->rowCount() === 0) {
                setFlash('error', 'Main category not found.');
            } else {
                setFlash('success', 'Main category deleted.');
            }
        } catch (Throwable $e) {
            setFlash('error', 'Could not delete main category.');
        }

        header('Location: categories.php');
        exit;
    }
}

[$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup, $mainCategoriesByPrimary] = loadCategoryData($pdo);

$primaryUsageMap = [];
$primaryUsageRows = $pdo->query('SELECT primary_category_id, COUNT(*) AS total FROM plants GROUP BY primary_category_id')->fetchAll();
foreach ($primaryUsageRows as $row) {
    $primaryUsageMap[(int) $row['primary_category_id']] = (int) $row['total'];
}

$mainUsageMap = [];
$mainUsageRows = $pdo->query('SELECT main_category_id, COUNT(*) AS total FROM plants GROUP BY main_category_id')->fetchAll();
foreach ($mainUsageRows as $row) {
    $mainUsageMap[(int) $row['main_category_id']] = (int) $row['total'];
}

$flash = getFlash();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Category Manager | Plant Dictionary</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <?php renderTopNav('categories'); ?>

    <main class="page-grid one-col">
        <section class="card full-span" id="categories">
            <div class="card-header">
                <h2>Category Manager</h2>
                <p>Add, rename, move, or delete primary and main categories.</p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endif; ?>

            <div class="category-forms">
                <form method="post" class="category-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="category_primary_add">
                    <h3>Add Primary Category</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" placeholder="e.g., Medicinal Plants" required>
                    </label>
                    <button type="submit" class="btn btn-primary btn-small">Add Primary</button>
                </form>

                <form method="post" class="category-form">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="category_main_add">
                    <h3>Add Main Category</h3>
                    <label class="field">
                        <span>Primary Category</span>
                        <select name="primary_category_id" required>
                            <option value="">Select</option>
                            <?php foreach ($primaryCategories as $category): ?>
                                <option value="<?php echo e((string) $category['id']); ?>"><?php echo e($category['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span>Main Category Name</span>
                        <input type="text" name="name" placeholder="e.g., Ferns" required>
                    </label>
                    <button type="submit" class="btn btn-primary btn-small">Add Main</button>
                </form>
            </div>

            <div class="category-tables">
                <div class="table-wrap">
                    <h3>Primary Categories</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Plants</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($primaryCategories as $category): ?>
                                <?php $primaryId = (int) $category['id']; ?>
                                <tr>
                                    <td><?php echo e((string) $primaryId); ?></td>
                                    <td>
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="category_primary_update">
                                            <input type="hidden" name="category_id" value="<?php echo e((string) $primaryId); ?>">
                                            <input type="text" name="name" value="<?php echo e($category['name']); ?>" required>
                                            <button type="submit" class="btn btn-secondary btn-small">Update</button>
                                        </form>
                                    </td>
                                    <td><?php echo e((string) ($primaryUsageMap[$primaryId] ?? 0)); ?></td>
                                    <td>
                                        <form method="post" onsubmit="return confirm('Delete this primary category?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="category_primary_delete">
                                            <input type="hidden" name="category_id" value="<?php echo e((string) $primaryId); ?>">
                                            <button type="submit" class="btn btn-danger btn-small">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="table-wrap">
                    <h3>Main Categories</h3>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Main Category</th>
                                <th>Primary</th>
                                <th>Plants</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mainCategoriesRows as $mainCategory): ?>
                                <?php
                                    $mainId = (int) $mainCategory['id'];
                                    $rowPrimaryId = (int) $mainCategory['primary_category_id'];
                                    $updateFormId = 'main-update-' . $mainId;
                                ?>
                                <tr>
                                    <td>
                                        <form id="<?php echo e($updateFormId); ?>" method="post" class="hidden-form">
                                            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="action" value="category_main_update">
                                            <input type="hidden" name="main_category_id" value="<?php echo e((string) $mainId); ?>">
                                        </form>
                                        <?php echo e((string) $mainId); ?>
                                    </td>
                                    <td>
                                        <input type="text" name="name" value="<?php echo e($mainCategory['name']); ?>" form="<?php echo e($updateFormId); ?>" required>
                                    </td>
                                    <td>
                                        <select name="primary_category_id" form="<?php echo e($updateFormId); ?>" required>
                                            <?php foreach ($primaryCategories as $primaryCategory): ?>
                                                <option value="<?php echo e((string) $primaryCategory['id']); ?>" <?php echo $rowPrimaryId === (int) $primaryCategory['id'] ? 'selected' : ''; ?>>
                                                    <?php echo e($primaryCategory['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><?php echo e((string) ($mainUsageMap[$mainId] ?? 0)); ?></td>
                                    <td>
                                        <div class="inline-actions">
                                            <button type="submit" class="btn btn-secondary btn-small" form="<?php echo e($updateFormId); ?>">Update</button>
                                            <form method="post" onsubmit="return confirm('Delete this main category?');">
                                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                                <input type="hidden" name="action" value="category_main_delete">
                                                <input type="hidden" name="main_category_id" value="<?php echo e((string) $mainId); ?>">
                                                <button type="submit" class="btn btn-danger btn-small">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
    <script src="assets/app.js"></script>
</body>
</html>
