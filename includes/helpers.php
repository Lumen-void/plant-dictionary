<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('setFlash')) {
    function setFlash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }
}

if (!function_exists('getFlash')) {
    function getFlash(): ?array
    {
        if (!isset($_SESSION['flash'])) {
            return null;
        }

        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);

        return $flash;
    }
}

if (!function_exists('csvFromArray')) {
    function csvFromArray(array $values): ?string
    {
        $values = array_values(array_filter(array_map(static fn ($value) => trim((string) $value), $values)));
        return $values === [] ? null : implode(', ', $values);
    }
}

if (!function_exists('arrayFromCsv')) {
    function arrayFromCsv(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}

if (!function_exists('normalizeMulti')) {
    function normalizeMulti(array $submitted, array $allowed): array
    {
        $allowedLookup = array_flip($allowed);
        $normalized = [];

        foreach ($submitted as $item) {
            $value = trim((string) $item);
            if ($value !== '' && isset($allowedLookup[$value])) {
                $normalized[] = $value;
            }
        }

        return array_values(array_unique($normalized));
    }
}

if (!function_exists('parseDecimal')) {
    function parseDecimal(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);
        if ($value === '' || !is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}

if (!function_exists('parseImageUrls')) {
    function parseImageUrls(string $multiline): array
    {
        if (trim($multiline) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $multiline) ?: [])));
    }
}

if (!function_exists('getPlantOptions')) {
    function getPlantOptions(): array
    {
        return [
            'leafRetentionOptions' => ['Evergreen', 'Deciduous', 'Semi-deciduous'],
            'growthHabitOptions' => ['Upright', 'Spreading', 'Clumping', 'Weeping'],
            'canopyShapeOptions' => ['Round', 'Columnar', 'Spreading'],
            'climaticZoneOptions' => ['Tropical', 'Sub-Tropical', 'Arid', 'Semi-Arid', 'Temperate', 'Continental', 'Mediterranean', 'Highland'],
            'climaticAdaptabilityOptions' => ['Heat Tolerant', 'Cold Tolerant', 'Frost Sensitive', 'Drought Tolerant', 'Humidity Tolerant', 'Wind Tolerant'],
            'sunlightOptions' => ['Full Sun', 'Partial', 'Shade'],
            'transplantSensitivityOptions' => ['Low', 'Medium', 'High'],
            'trainingPruningOptions' => ['Monthly', 'Quarterly', 'Annual', 'Supportive Season'],
        ];
    }
}

if (!function_exists('getDefaultPlantForm')) {
    function getDefaultPlantForm(): array
    {
        return [
            'id' => 0,
            'primary_category_id' => '',
            'main_category_id' => '',
            'common_names' => '',
            'scientific_name' => '',
            'plant_type' => '',
            'leaf_retention_type' => '',
            'growth_habit' => [],
            'growth_rate' => '',
            'mature_height_m' => '',
            'mature_spread_m' => '',
            'canopy_shape' => '',
            'foliage_details' => '',
            'native_region' => '',
            'climatic_zone' => '',
            'climatic_adaptability' => [],
            'sunlight_requirement' => [],
            'temperature_min_c' => '',
            'temperature_max_c' => '',
            'water_requirement' => '',
            'wind_requirement' => '',
            'soil_type' => '',
            'primary_uses' => '',
            'planting_months' => '',
            'transplant_sensitivity' => '',
            'common_pest_disease' => '',
            'training_pruning_frequency' => '',
            'fertilizer_schedule' => '',
            'special_tags' => '',
            'description' => '',
            'image_urls' => '',
            'replace_images' => false,
            'existing_images' => [],
        ];
    }
}

if (!function_exists('loadCategoryData')) {
    function loadCategoryData(PDO $pdo): array
    {
        $primaryCategories = $pdo->query('SELECT id, name FROM primary_categories ORDER BY id')->fetchAll();
        $mainCategoriesRows = $pdo->query('SELECT id, primary_category_id, name FROM main_categories ORDER BY primary_category_id, name')->fetchAll();

        $primaryCategoryIds = array_map(static fn (array $row): int => (int) $row['id'], $primaryCategories);
        $mainCategoryLookup = [];
        $mainCategoriesByPrimary = [];

        foreach ($mainCategoriesRows as $row) {
            $mainId = (int) $row['id'];
            $primaryId = (int) $row['primary_category_id'];

            $mainCategoryLookup[$mainId] = $primaryId;
            $mainCategoriesByPrimary[$primaryId][] = [
                'id' => $mainId,
                'name' => $row['name'],
            ];
        }

        return [$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup, $mainCategoriesByPrimary];
    }
}

if (!function_exists('ensureCsrfToken')) {
    function ensureCsrfToken(): void
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}

if (!function_exists('tableExists')) {
    function tableExists(PDO $pdo, string $tableName): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name');
        $stmt->execute(['table_name' => $tableName]);
        return (int) $stmt->fetchColumn() > 0;
    }
}

if (!function_exists('columnExists')) {
    function columnExists(PDO $pdo, string $tableName, string $columnName): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table_name AND column_name = :column_name');
        $stmt->execute([
            'table_name' => $tableName,
            'column_name' => $columnName,
        ]);
        return (int) $stmt->fetchColumn() > 0;
    }
}

if (!function_exists('indexExists')) {
    function indexExists(PDO $pdo, string $tableName, string $indexName): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = :table_name AND index_name = :index_name');
        $stmt->execute([
            'table_name' => $tableName,
            'index_name' => $indexName,
        ]);
        return (int) $stmt->fetchColumn() > 0;
    }
}

if (!function_exists('ensureIndex')) {
    function ensureIndex(PDO $pdo, string $tableName, string $indexName, string $createSql): void
    {
        if (!indexExists($pdo, $tableName, $indexName)) {
            try {
                $pdo->exec($createSql);
            } catch (Throwable $e) {
                // Ignore index creation failures in migration-safe mode.
            }
        }
    }
}

if (!function_exists('runMigrations')) {
    function runMigrations(PDO $pdo): void
    {
        static $ran = false;
        if ($ran) {
            return;
        }
        $ran = true;

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS search_presets (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                filters_json TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS plant_tasks (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                plant_id INT UNSIGNED NOT NULL,
                task_type ENUM("pruning", "fertilizer") NOT NULL,
                task_label VARCHAR(255) NOT NULL,
                due_date DATE NOT NULL,
                status ENUM("pending", "done") NOT NULL DEFAULT "pending",
                source_text VARCHAR(255) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_plant_tasks_plant FOREIGN KEY (plant_id) REFERENCES plants(id) ON DELETE CASCADE
            ) ENGINE=InnoDB'
        );

        if (tableExists($pdo, 'plant_images')) {
            if (!columnExists($pdo, 'plant_images', 'sort_order')) {
                $pdo->exec('ALTER TABLE plant_images ADD COLUMN sort_order INT NOT NULL DEFAULT 0 AFTER image_type');
            }

            if (!columnExists($pdo, 'plant_images', 'is_cover')) {
                $pdo->exec('ALTER TABLE plant_images ADD COLUMN is_cover TINYINT(1) NOT NULL DEFAULT 0 AFTER image_type');
            }

            $pdo->exec('UPDATE plant_images SET sort_order = id WHERE sort_order = 0');

            $pdo->exec(
                'UPDATE plant_images pi
                 JOIN (
                    SELECT plant_id, SUM(is_cover) AS cover_count
                    FROM plant_images
                    GROUP BY plant_id
                 ) cover_data ON cover_data.plant_id = pi.plant_id
                 JOIN (
                    SELECT plant_id, MIN(id) AS min_id
                    FROM plant_images
                    GROUP BY plant_id
                 ) first_image ON first_image.plant_id = pi.plant_id
                 SET pi.is_cover = 1
                 WHERE cover_data.cover_count = 0
                   AND pi.id = first_image.min_id'
            );
        }

        ensureIndex($pdo, 'plants', 'idx_plants_scientific', 'CREATE INDEX idx_plants_scientific ON plants(scientific_name)');
        ensureIndex($pdo, 'plants', 'idx_plants_common', 'CREATE INDEX idx_plants_common ON plants(common_names(150))');
        ensureIndex($pdo, 'plants', 'idx_plants_climatic_zone', 'CREATE INDEX idx_plants_climatic_zone ON plants(climatic_zone)');
        ensureIndex($pdo, 'plants', 'idx_plants_sunlight', 'CREATE INDEX idx_plants_sunlight ON plants(sunlight_requirement)');
        ensureIndex($pdo, 'plants', 'idx_plants_special_tags', 'CREATE INDEX idx_plants_special_tags ON plants(special_tags)');
        ensureIndex($pdo, 'plants', 'idx_plants_updated_at', 'CREATE INDEX idx_plants_updated_at ON plants(updated_at)');
        ensureIndex($pdo, 'plants', 'idx_plants_height', 'CREATE INDEX idx_plants_height ON plants(mature_height_m)');
        ensureIndex($pdo, 'plants', 'idx_plants_pruning_freq', 'CREATE INDEX idx_plants_pruning_freq ON plants(training_pruning_frequency)');

        ensureIndex($pdo, 'plant_images', 'idx_plant_images_cover_sort', 'CREATE INDEX idx_plant_images_cover_sort ON plant_images(plant_id, is_cover, sort_order, id)');
        ensureIndex($pdo, 'plant_tasks', 'idx_plant_tasks_due', 'CREATE INDEX idx_plant_tasks_due ON plant_tasks(due_date, status)');
        ensureIndex($pdo, 'plant_tasks', 'idx_plant_tasks_plant', 'CREATE INDEX idx_plant_tasks_plant ON plant_tasks(plant_id, status)');
        ensureIndex($pdo, 'search_presets', 'idx_search_presets_name', 'CREATE INDEX idx_search_presets_name ON search_presets(name)');
    }
}

if (!function_exists('renderTopNav')) {
    function renderTopNav(string $activePage): void
    {
        $pages = [
            'dashboard' => ['label' => 'Dashboard', 'href' => 'index.php'],
            'dictionary' => ['label' => 'Plant Dictionary', 'href' => 'dictionary.php'],
            'plants' => ['label' => 'Plant Explorer', 'href' => 'plants.php'],
            'add-plant' => ['label' => 'Add Plant', 'href' => 'add-plant.php'],
            'categories' => ['label' => 'Category Manager', 'href' => 'categories.php'],
        ];

        echo '<header class="page-header" data-site-header>';
        echo '  <div class="page-header-main">';
        echo '      <div class="brand-block">';
        echo '          <h1>Plant Dictionary Manager</h1>';
        echo '          <p>Multi-page workflow with search, media, and API-ready data.</p>';
        echo '      </div>';
        echo '      <button type="button" class="nav-toggle" data-nav-toggle aria-expanded="false" aria-controls="site-nav">Menu</button>';
        echo '  </div>';
        echo '  <nav class="header-actions" id="site-nav" data-nav-links>';

        foreach ($pages as $key => $page) {
            $class = $key === $activePage ? 'btn btn-primary is-active' : 'btn btn-secondary';
            echo '<a class="' . $class . '" href="' . e($page['href']) . '">' . e($page['label']) . '</a>';
        }

        echo '  </nav>';
        echo '</header>';
    }
}

if (!function_exists('findDuplicatePlantId')) {
    function findDuplicatePlantId(PDO $pdo, string $scientificName, int $mainCategoryId, int $excludePlantId = 0): ?int
    {
        $sql = 'SELECT id
                FROM plants
                WHERE scientific_name = :scientific_name
                  AND main_category_id = :main_category_id';

        $params = [
            'scientific_name' => trim($scientificName),
            'main_category_id' => $mainCategoryId,
        ];

        if ($excludePlantId > 0) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludePlantId;
        }

        $sql .= ' LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();

        return $value !== false ? (int) $value : null;
    }
}

if (!function_exists('normalizePlantImageSort')) {
    function normalizePlantImageSort(PDO $pdo, int $plantId): void
    {
        $stmt = $pdo->prepare('SELECT id FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
        $stmt->execute(['plant_id' => $plantId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $updateStmt = $pdo->prepare('UPDATE plant_images SET sort_order = :sort_order WHERE id = :id');
        $order = 1;
        foreach ($ids as $id) {
            $updateStmt->execute([
                'sort_order' => $order,
                'id' => (int) $id,
            ]);
            $order++;
        }
    }
}

if (!function_exists('ensurePlantImageCover')) {
    function ensurePlantImageCover(PDO $pdo, int $plantId): void
    {
        $coverStmt = $pdo->prepare('SELECT COUNT(*) FROM plant_images WHERE plant_id = :plant_id AND is_cover = 1');
        $coverStmt->execute(['plant_id' => $plantId]);
        $hasCover = (int) $coverStmt->fetchColumn() > 0;

        if (!$hasCover) {
            $firstStmt = $pdo->prepare('SELECT id FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC LIMIT 1');
            $firstStmt->execute(['plant_id' => $plantId]);
            $firstId = $firstStmt->fetchColumn();
            if ($firstId !== false) {
                $setCoverStmt = $pdo->prepare('UPDATE plant_images SET is_cover = 1 WHERE id = :id');
                $setCoverStmt->execute(['id' => (int) $firstId]);
            }
        }
    }
}

if (!function_exists('getNextPlantImageSortOrder')) {
    function getNextPlantImageSortOrder(PDO $pdo, int $plantId): int
    {
        $stmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM plant_images WHERE plant_id = :plant_id');
        $stmt->execute(['plant_id' => $plantId]);
        $max = (int) $stmt->fetchColumn();
        return $max + 1;
    }
}

if (!function_exists('calculatePlantCompleteness')) {
    function calculatePlantCompleteness(array $plant, int $imageCount): array
    {
        $checks = [
            !empty($plant['common_names']),
            !empty($plant['scientific_name']),
            !empty($plant['plant_type']),
            !empty($plant['leaf_retention_type']),
            !empty($plant['growth_habit']),
            !empty($plant['climatic_zone']),
            !empty($plant['sunlight_requirement']),
            !empty($plant['water_requirement']),
            !empty($plant['soil_type']),
            !empty($plant['description']),
            !empty($plant['special_tags']),
            $imageCount > 0,
        ];

        $missingLabels = [
            'Common Name',
            'Scientific Name',
            'Plant Type',
            'Leaf Retention',
            'Growth Habit',
            'Climatic Zone',
            'Sunlight',
            'Water Requirement',
            'Soil Type',
            'Description',
            'Special Tags',
            'Images',
        ];

        $completeCount = 0;
        $missing = [];
        foreach ($checks as $index => $isComplete) {
            if ($isComplete) {
                $completeCount++;
            } else {
                $missing[] = $missingLabels[$index];
            }
        }

        $score = (int) round(($completeCount / count($checks)) * 100);
        $status = 'low';
        if ($score >= 80) {
            $status = 'good';
        } elseif ($score >= 50) {
            $status = 'warn';
        }

        return [
            'score' => $score,
            'status' => $status,
            'missing' => $missing,
        ];
    }
}

if (!function_exists('monthsFromPruningFrequency')) {
    function monthsFromPruningFrequency(?string $frequency): ?int
    {
        if ($frequency === null || trim($frequency) === '') {
            return null;
        }

        return match (trim($frequency)) {
            'Monthly' => 1,
            'Quarterly' => 3,
            'Annual' => 12,
            'Supportive Season' => 6,
            default => null,
        };
    }
}

if (!function_exists('monthsFromFertilizerSchedule')) {
    function monthsFromFertilizerSchedule(?string $schedule): ?int
    {
        if ($schedule === null || trim($schedule) === '') {
            return null;
        }

        $normalized = strtolower($schedule);

        if (str_contains($normalized, 'monthly') || str_contains($normalized, 'every month')) {
            return 1;
        }

        if (str_contains($normalized, 'quarterly') || str_contains($normalized, 'every 3 month')) {
            return 3;
        }

        if (str_contains($normalized, 'annual') || str_contains($normalized, 'yearly') || str_contains($normalized, 'every year')) {
            return 12;
        }

        if (preg_match('/every\s+(\d+)\s+month/', $normalized, $matches)) {
            $months = (int) $matches[1];
            return $months > 0 ? $months : null;
        }

        return 3;
    }
}

if (!function_exists('addRecurringPlantTasks')) {
    function addRecurringPlantTasks(PDO $pdo, int $plantId, string $taskType, string $taskLabel, ?string $sourceText, int $monthsInterval, DateTimeImmutable $startDate, DateTimeImmutable $endDate): void
    {
        if ($monthsInterval <= 0) {
            return;
        }

        $insertStmt = $pdo->prepare(
            'INSERT INTO plant_tasks (plant_id, task_type, task_label, due_date, status, source_text)
             VALUES (:plant_id, :task_type, :task_label, :due_date, "pending", :source_text)'
        );

        $dueDate = $startDate;
        while ($dueDate <= $endDate) {
            $insertStmt->execute([
                'plant_id' => $plantId,
                'task_type' => $taskType,
                'task_label' => $taskLabel,
                'due_date' => $dueDate->format('Y-m-d'),
                'source_text' => $sourceText,
            ]);
            $dueDate = $dueDate->modify('+' . $monthsInterval . ' months');
        }
    }
}

if (!function_exists('regeneratePlantTasks')) {
    function regeneratePlantTasks(PDO $pdo, int $plantId): void
    {
        $plantStmt = $pdo->prepare(
            'SELECT id, common_names, scientific_name, training_pruning_frequency, fertilizer_schedule
             FROM plants
             WHERE id = :id'
        );
        $plantStmt->execute(['id' => $plantId]);
        $plant = $plantStmt->fetch();

        if (!$plant) {
            return;
        }

        $deleteStmt = $pdo->prepare('DELETE FROM plant_tasks WHERE plant_id = :plant_id');
        $deleteStmt->execute(['plant_id' => $plantId]);

        $plantLabel = trim((string) ($plant['common_names'] ?: $plant['scientific_name'] ?: 'Plant #' . $plantId));
        $startDate = new DateTimeImmutable('first day of next month');
        $endDate = $startDate->modify('+12 months');

        $pruningInterval = monthsFromPruningFrequency($plant['training_pruning_frequency'] ?? null);
        if ($pruningInterval !== null) {
            addRecurringPlantTasks(
                $pdo,
                $plantId,
                'pruning',
                'Pruning - ' . $plantLabel,
                $plant['training_pruning_frequency'] ?? null,
                $pruningInterval,
                $startDate,
                $endDate
            );
        }

        $fertilizerInterval = monthsFromFertilizerSchedule($plant['fertilizer_schedule'] ?? null);
        if ($fertilizerInterval !== null) {
            addRecurringPlantTasks(
                $pdo,
                $plantId,
                'fertilizer',
                'Fertilizer - ' . $plantLabel,
                $plant['fertilizer_schedule'] ?? null,
                $fertilizerInterval,
                $startDate,
                $endDate
            );
        }
    }
}

if (!function_exists('regenerateAllPlantTasks')) {
    function regenerateAllPlantTasks(PDO $pdo): int
    {
        $plantIds = $pdo->query('SELECT id FROM plants')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($plantIds as $plantId) {
            regeneratePlantTasks($pdo, (int) $plantId);
        }
        return count($plantIds);
    }
}

if (!function_exists('normalizeImportHeader')) {
    function normalizeImportHeader(string $header): string
    {
        $header = strtolower(trim($header));
        $header = preg_replace('/[^a-z0-9]+/', '_', $header) ?? '';
        return trim($header, '_');
    }
}

if (!function_exists('readCsvRows')) {
    function readCsvRows(string $filePath): array
    {
        $rows = [];
        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open CSV file.');
        }

        while (($data = fgetcsv($handle)) !== false) {
            $rows[] = $data;
        }

        fclose($handle);
        return $rows;
    }
}

if (!function_exists('excelColumnToIndex')) {
    function excelColumnToIndex(string $column): int
    {
        $column = strtoupper($column);
        $index = 0;
        $length = strlen($column);
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($column[$i]) - 64);
        }
        return $index - 1;
    }
}

if (!function_exists('readXlsxRows')) {
    function readXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Unable to open XLSX file.');
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            $zip->close();
            throw new RuntimeException('XLSX sheet1.xml not found.');
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $shared = simplexml_load_string($sharedXml);
            if ($shared) {
                $shared->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $items = $shared->xpath('//a:si');
                if (is_array($items)) {
                    foreach ($items as $item) {
                        $textNodes = $item->xpath('.//a:t');
                        $text = '';
                        if (is_array($textNodes)) {
                            foreach ($textNodes as $node) {
                                $text .= (string) $node;
                            }
                        }
                        $sharedStrings[] = $text;
                    }
                }
            }
        }

        $sheet = simplexml_load_string($sheetXml);
        if (!$sheet) {
            $zip->close();
            throw new RuntimeException('Invalid XLSX sheet XML.');
        }

        $sheet->registerXPathNamespace('a', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rowNodes = $sheet->xpath('//a:sheetData/a:row');

        $rows = [];
        if (is_array($rowNodes)) {
            foreach ($rowNodes as $rowNode) {
                $row = [];
                $cellNodes = $rowNode->xpath('a:c');
                if (!is_array($cellNodes)) {
                    $rows[] = $row;
                    continue;
                }

                foreach ($cellNodes as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if (!preg_match('/([A-Z]+)\d+/', $ref, $matches)) {
                        continue;
                    }

                    $index = excelColumnToIndex($matches[1]);
                    $type = (string) ($cell['t'] ?? '');
                    $value = '';

                    if ($type === 's') {
                        $sharedIndex = (int) ($cell->v ?? -1);
                        $value = $sharedStrings[$sharedIndex] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $value = (string) ($cell->is->t ?? '');
                    } else {
                        $value = (string) ($cell->v ?? '');
                    }

                    $row[$index] = $value;
                }

                if ($row !== []) {
                    ksort($row);
                    $maxIndex = max(array_keys($row));
                    $normalized = [];
                    for ($i = 0; $i <= $maxIndex; $i++) {
                        $normalized[] = isset($row[$i]) ? trim((string) $row[$i]) : '';
                    }
                    $rows[] = $normalized;
                } else {
                    $rows[] = [];
                }
            }
        }

        $zip->close();
        return $rows;
    }
}

if (!function_exists('readTabularRows')) {
    function readTabularRows(string $filePath, string $extension): array
    {
        return match (strtolower($extension)) {
            'csv' => readCsvRows($filePath),
            'xlsx' => readXlsxRows($filePath),
            default => throw new RuntimeException('Unsupported file format. Use CSV or XLSX.'),
        };
    }
}

if (!function_exists('normalizePlantFilters')) {
    function normalizePlantFilters(array $input, array $primaryCategoryIds, array $mainCategoryLookup, array $climaticZoneOptions, array $sunlightOptions): array
    {
        $filters = [
            'q' => trim((string) ($input['q'] ?? '')),
            'search_primary_category_id' => (int) ($input['search_primary_category_id'] ?? 0),
            'search_main_category_id' => (int) ($input['search_main_category_id'] ?? 0),
            'climatic_zone_filter' => trim((string) ($input['climatic_zone_filter'] ?? '')),
            'sunlight_filter' => trim((string) ($input['sunlight_filter'] ?? '')),
            'height_min_filter' => trim((string) ($input['height_min_filter'] ?? '')),
            'height_max_filter' => trim((string) ($input['height_max_filter'] ?? '')),
            'pests_filter' => trim((string) ($input['pests_filter'] ?? '')),
            'tags_filter' => trim((string) ($input['tags_filter'] ?? '')),
            'sort_by' => trim((string) ($input['sort_by'] ?? 'updated_at')),
            'sort_dir' => strtoupper(trim((string) ($input['sort_dir'] ?? 'DESC'))),
            'page' => max(1, (int) ($input['page'] ?? 1)),
            'per_page' => (int) ($input['per_page'] ?? 12),
            'preset_id' => max(0, (int) ($input['preset_id'] ?? 0)),
        ];

        if (!in_array($filters['search_primary_category_id'], $primaryCategoryIds, true)) {
            $filters['search_primary_category_id'] = 0;
        }

        if (!isset($mainCategoryLookup[$filters['search_main_category_id']])) {
            $filters['search_main_category_id'] = 0;
        }

        if (
            $filters['search_primary_category_id'] > 0
            && $filters['search_main_category_id'] > 0
            && $mainCategoryLookup[$filters['search_main_category_id']] !== $filters['search_primary_category_id']
        ) {
            $filters['search_main_category_id'] = 0;
        }

        if ($filters['climatic_zone_filter'] !== '' && !in_array($filters['climatic_zone_filter'], $climaticZoneOptions, true)) {
            $filters['climatic_zone_filter'] = '';
        }

        if ($filters['sunlight_filter'] !== '' && !in_array($filters['sunlight_filter'], $sunlightOptions, true)) {
            $filters['sunlight_filter'] = '';
        }

        $heightMin = parseDecimal($filters['height_min_filter']);
        $heightMax = parseDecimal($filters['height_max_filter']);

        $filters['height_min_filter'] = $heightMin !== null ? (string) $heightMin : '';
        $filters['height_max_filter'] = $heightMax !== null ? (string) $heightMax : '';

        if ($heightMin !== null && $heightMax !== null && $heightMin > $heightMax) {
            $filters['height_max_filter'] = '';
        }

        $allowedSorts = ['updated_at', 'common_names', 'scientific_name', 'mature_height_m', 'created_at'];
        if (!in_array($filters['sort_by'], $allowedSorts, true)) {
            $filters['sort_by'] = 'updated_at';
        }

        if (!in_array($filters['sort_dir'], ['ASC', 'DESC'], true)) {
            $filters['sort_dir'] = 'DESC';
        }

        if (!in_array($filters['per_page'], [12, 24, 48], true)) {
            $filters['per_page'] = 12;
        }

        return $filters;
    }
}

if (!function_exists('buildPlantFilterSql')) {
    function buildPlantFilterSql(array $filters, array &$params): string
    {
        $params = [];
        $where = ' WHERE 1 = 1';

        if ($filters['search_primary_category_id'] > 0) {
            $where .= ' AND p.primary_category_id = :search_primary_category_id';
            $params['search_primary_category_id'] = $filters['search_primary_category_id'];
        }

        if ($filters['search_main_category_id'] > 0) {
            $where .= ' AND p.main_category_id = :search_main_category_id';
            $params['search_main_category_id'] = $filters['search_main_category_id'];
        }

        if ($filters['climatic_zone_filter'] !== '') {
            $where .= ' AND p.climatic_zone = :climatic_zone_filter';
            $params['climatic_zone_filter'] = $filters['climatic_zone_filter'];
        }

        if ($filters['sunlight_filter'] !== '') {
            $where .= ' AND p.sunlight_requirement LIKE :sunlight_filter';
            $params['sunlight_filter'] = '%' . $filters['sunlight_filter'] . '%';
        }

        if ($filters['height_min_filter'] !== '') {
            $where .= ' AND p.mature_height_m >= :height_min_filter';
            $params['height_min_filter'] = (float) $filters['height_min_filter'];
        }

        if ($filters['height_max_filter'] !== '') {
            $where .= ' AND p.mature_height_m <= :height_max_filter';
            $params['height_max_filter'] = (float) $filters['height_max_filter'];
        }

        if ($filters['pests_filter'] !== '') {
            $where .= ' AND p.common_pest_disease LIKE :pests_filter';
            $params['pests_filter'] = '%' . $filters['pests_filter'] . '%';
        }

        if ($filters['tags_filter'] !== '') {
            $where .= ' AND p.special_tags LIKE :tags_filter';
            $params['tags_filter'] = '%' . $filters['tags_filter'] . '%';
        }

        if ($filters['q'] !== '') {
            $wildcard = '%' . $filters['q'] . '%';
            $searchColumns = [
                'p.common_names',
                'p.scientific_name',
                'p.plant_type',
                'p.leaf_retention_type',
                'p.growth_habit',
                'p.growth_rate',
                'CAST(p.mature_height_m AS CHAR)',
                'CAST(p.mature_spread_m AS CHAR)',
                'p.canopy_shape',
                'p.foliage_details',
                'p.native_region',
                'p.climatic_zone',
                'p.climatic_adaptability',
                'p.sunlight_requirement',
                'CAST(p.temperature_min_c AS CHAR)',
                'CAST(p.temperature_max_c AS CHAR)',
                'p.water_requirement',
                'p.wind_requirement',
                'p.soil_type',
                'p.primary_uses',
                'p.planting_months',
                'p.transplant_sensitivity',
                'p.common_pest_disease',
                'p.training_pruning_frequency',
                'p.fertilizer_schedule',
                'p.special_tags',
                'p.description',
                'pc.name',
                'mc.name',
            ];

            $searchConditions = [];
            foreach ($searchColumns as $index => $column) {
                $placeholder = 'search_col_' . $index;
                $searchConditions[] = $column . ' LIKE :' . $placeholder;
                $params[$placeholder] = $wildcard;
            }

            $searchConditions[] = 'EXISTS (
                SELECT 1
                FROM plant_images pix
                WHERE pix.plant_id = p.id
                  AND pix.image_path LIKE :search_image_path
            )';
            $params['search_image_path'] = $wildcard;

            $where .= ' AND (' . implode(' OR ', $searchConditions) . ')';
        }

        return $where;
    }
}

if (!function_exists('buildSimplePdf')) {
    function buildSimplePdf(array $lines, string $title = 'Plant Export'): string
    {
        $escape = static function (string $text): string {
            $text = str_replace('\\', '\\\\', $text);
            $text = str_replace('(', '\\(', $text);
            return str_replace(')', '\\)', $text);
        };

        $lineHeight = 14;
        $linesPerPage = 44;
        $pages = array_chunk($lines, $linesPerPage);
        if ($pages === []) {
            $pages = [['No records found.']];
        }

        $objects = [];

        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';

        $pageObjectIds = [];
        $contentObjectIds = [];
        $currentId = 3;

        foreach ($pages as $_) {
            $pageObjectIds[] = $currentId;
            $contentObjectIds[] = $currentId + 1;
            $currentId += 2;
        }

        $fontObjectId = $currentId;

        $kids = implode(' ', array_map(static fn ($id) => $id . ' 0 R', $pageObjectIds));
        $objects[] = '<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($pageObjectIds) . ' >>';

        foreach ($pages as $pageIndex => $pageLines) {
            $pageObjectId = $pageObjectIds[$pageIndex];
            $contentObjectId = $contentObjectIds[$pageIndex];

            $objects[$pageObjectId - 1] =
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 ' . $fontObjectId . ' 0 R >> >> /Contents ' . $contentObjectId . ' 0 R >>';

            $streamLines = [];
            $streamLines[] = 'BT';
            $streamLines[] = '/F1 10 Tf';
            $streamLines[] = '50 800 Td';
            $streamLines[] = '(' . $escape($title . ' - Page ' . ($pageIndex + 1) . ' / ' . count($pages)) . ') Tj';
            $streamLines[] = '0 -' . $lineHeight . ' Td';

            foreach ($pageLines as $line) {
                $streamLines[] = '(' . $escape($line) . ') Tj';
                $streamLines[] = '0 -' . $lineHeight . ' Td';
            }

            $streamLines[] = 'ET';
            $stream = implode("\n", $streamLines);

            $objects[$contentObjectId - 1] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        }

        $objects[$fontObjectId - 1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $index => $objectBody) {
            $objectNumber = $index + 1;
            $offsets[$objectNumber] = strlen($pdf);
            $pdf .= $objectNumber . " 0 obj\n" . $objectBody . "\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref' . "\n";
        $pdf .= '0 ' . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
        }

        $pdf .= 'trailer << /Size ' . (count($objects) + 1) . ' /Root 1 0 R >>' . "\n";
        $pdf .= 'startxref' . "\n";
        $pdf .= $xrefOffset . "\n";
        $pdf .= '%%EOF';

        return $pdf;
    }
}

runMigrations($pdo);
