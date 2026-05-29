<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

$options = getPlantOptions();
$leafRetentionOptions = $options['leafRetentionOptions'];
$growthHabitOptions = $options['growthHabitOptions'];
$canopyShapeOptions = $options['canopyShapeOptions'];
$climaticZoneOptions = $options['climaticZoneOptions'];
$climaticAdaptabilityOptions = $options['climaticAdaptabilityOptions'];
$sunlightOptions = $options['sunlightOptions'];
$transplantSensitivityOptions = $options['transplantSensitivityOptions'];
$trainingPruningOptions = $options['trainingPruningOptions'];

$form = getDefaultPlantForm();
$errors = [];
$importReport = $_SESSION['import_report'] ?? null;
unset($_SESSION['import_report']);

[$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup, $mainCategoriesByPrimary] = loadCategoryData($pdo);

$primaryByName = [];
foreach ($primaryCategories as $primaryCategory) {
    $primaryByName[strtolower(trim((string) $primaryCategory['name']))] = (int) $primaryCategory['id'];
}

$mainByName = [];
$mainByPrimaryAndName = [];
foreach ($mainCategoriesRows as $mainCategory) {
    $mainId = (int) $mainCategory['id'];
    $primaryId = (int) $mainCategory['primary_category_id'];
    $nameKey = strtolower(trim((string) $mainCategory['name']));

    $mainByName[$nameKey] ??= $mainId;
    $mainByPrimaryAndName[$primaryId . '|' . $nameKey] = $mainId;
}

$plantInsertSql = 'INSERT INTO plants (
    primary_category_id,
    main_category_id,
    common_names,
    scientific_name,
    plant_type,
    leaf_retention_type,
    growth_habit,
    growth_rate,
    mature_height_m,
    mature_spread_m,
    canopy_shape,
    foliage_details,
    native_region,
    climatic_zone,
    climatic_adaptability,
    sunlight_requirement,
    temperature_min_c,
    temperature_max_c,
    water_requirement,
    wind_requirement,
    soil_type,
    primary_uses,
    planting_months,
    transplant_sensitivity,
    common_pest_disease,
    training_pruning_frequency,
    fertilizer_schedule,
    special_tags,
    description
) VALUES (
    :primary_category_id,
    :main_category_id,
    :common_names,
    :scientific_name,
    :plant_type,
    :leaf_retention_type,
    :growth_habit,
    :growth_rate,
    :mature_height_m,
    :mature_spread_m,
    :canopy_shape,
    :foliage_details,
    :native_region,
    :climatic_zone,
    :climatic_adaptability,
    :sunlight_requirement,
    :temperature_min_c,
    :temperature_max_c,
    :water_requirement,
    :wind_requirement,
    :soil_type,
    :primary_uses,
    :planting_months,
    :transplant_sensitivity,
    :common_pest_disease,
    :training_pruning_frequency,
    :fertilizer_schedule,
    :special_tags,
    :description
)';

$plantUpdateSql = 'UPDATE plants SET
    primary_category_id = :primary_category_id,
    main_category_id = :main_category_id,
    common_names = :common_names,
    scientific_name = :scientific_name,
    plant_type = :plant_type,
    leaf_retention_type = :leaf_retention_type,
    growth_habit = :growth_habit,
    growth_rate = :growth_rate,
    mature_height_m = :mature_height_m,
    mature_spread_m = :mature_spread_m,
    canopy_shape = :canopy_shape,
    foliage_details = :foliage_details,
    native_region = :native_region,
    climatic_zone = :climatic_zone,
    climatic_adaptability = :climatic_adaptability,
    sunlight_requirement = :sunlight_requirement,
    temperature_min_c = :temperature_min_c,
    temperature_max_c = :temperature_max_c,
    water_requirement = :water_requirement,
    wind_requirement = :wind_requirement,
    soil_type = :soil_type,
    primary_uses = :primary_uses,
    planting_months = :planting_months,
    transplant_sensitivity = :transplant_sensitivity,
    common_pest_disease = :common_pest_disease,
    training_pruning_frequency = :training_pruning_frequency,
    fertilizer_schedule = :fertilizer_schedule,
    special_tags = :special_tags,
    description = :description
WHERE id = :id';

$validatePlantInput = static function (array $input, int $excludePlantId = 0) use (
    $pdo,
    $primaryCategoryIds,
    $mainCategoryLookup,
    $leafRetentionOptions,
    $growthHabitOptions,
    $canopyShapeOptions,
    $climaticZoneOptions,
    $climaticAdaptabilityOptions,
    $sunlightOptions,
    $transplantSensitivityOptions,
    $trainingPruningOptions
): array {
    $localErrors = [];

    $prepared = [
        'primary_category_id' => (int) ($input['primary_category_id'] ?? 0),
        'main_category_id' => (int) ($input['main_category_id'] ?? 0),
        'common_names' => trim((string) ($input['common_names'] ?? '')),
        'scientific_name' => trim((string) ($input['scientific_name'] ?? '')),
        'plant_type' => trim((string) ($input['plant_type'] ?? '')),
        'leaf_retention_type' => trim((string) ($input['leaf_retention_type'] ?? '')),
        'growth_habit' => $input['growth_habit'] ?? [],
        'growth_rate' => trim((string) ($input['growth_rate'] ?? '')),
        'mature_height_m' => trim((string) ($input['mature_height_m'] ?? '')),
        'mature_spread_m' => trim((string) ($input['mature_spread_m'] ?? '')),
        'canopy_shape' => trim((string) ($input['canopy_shape'] ?? '')),
        'foliage_details' => trim((string) ($input['foliage_details'] ?? '')),
        'native_region' => trim((string) ($input['native_region'] ?? '')),
        'climatic_zone' => trim((string) ($input['climatic_zone'] ?? '')),
        'climatic_adaptability' => $input['climatic_adaptability'] ?? [],
        'sunlight_requirement' => $input['sunlight_requirement'] ?? [],
        'temperature_min_c' => trim((string) ($input['temperature_min_c'] ?? '')),
        'temperature_max_c' => trim((string) ($input['temperature_max_c'] ?? '')),
        'water_requirement' => trim((string) ($input['water_requirement'] ?? '')),
        'wind_requirement' => trim((string) ($input['wind_requirement'] ?? '')),
        'soil_type' => trim((string) ($input['soil_type'] ?? '')),
        'primary_uses' => trim((string) ($input['primary_uses'] ?? '')),
        'planting_months' => trim((string) ($input['planting_months'] ?? '')),
        'transplant_sensitivity' => trim((string) ($input['transplant_sensitivity'] ?? '')),
        'common_pest_disease' => trim((string) ($input['common_pest_disease'] ?? '')),
        'training_pruning_frequency' => trim((string) ($input['training_pruning_frequency'] ?? '')),
        'fertilizer_schedule' => trim((string) ($input['fertilizer_schedule'] ?? '')),
        'special_tags' => trim((string) ($input['special_tags'] ?? '')),
        'description' => trim((string) ($input['description'] ?? '')),
        'image_urls' => trim((string) ($input['image_urls'] ?? '')),
    ];

    if (!is_array($prepared['growth_habit'])) {
        $prepared['growth_habit'] = arrayFromCsv((string) $prepared['growth_habit']);
    }
    if (!is_array($prepared['climatic_adaptability'])) {
        $prepared['climatic_adaptability'] = arrayFromCsv((string) $prepared['climatic_adaptability']);
    }
    if (!is_array($prepared['sunlight_requirement'])) {
        $prepared['sunlight_requirement'] = arrayFromCsv((string) $prepared['sunlight_requirement']);
    }

    $prepared['growth_habit'] = normalizeMulti($prepared['growth_habit'], $growthHabitOptions);
    $prepared['climatic_adaptability'] = normalizeMulti($prepared['climatic_adaptability'], $climaticAdaptabilityOptions);
    $prepared['sunlight_requirement'] = normalizeMulti($prepared['sunlight_requirement'], $sunlightOptions);

    if (!in_array($prepared['primary_category_id'], $primaryCategoryIds, true)) {
        $localErrors[] = 'Choose a valid primary category.';
    }

    if (!isset($mainCategoryLookup[$prepared['main_category_id']])) {
        $localErrors[] = 'Choose a valid main category.';
    }

    if (
        $prepared['main_category_id'] > 0
        && isset($mainCategoryLookup[$prepared['main_category_id']])
        && $mainCategoryLookup[$prepared['main_category_id']] !== $prepared['primary_category_id']
    ) {
        $localErrors[] = 'Main category does not belong to selected primary category.';
    }

    if ($prepared['common_names'] === '' || strlen($prepared['common_names']) < 2) {
        $localErrors[] = 'Common name is required and must be at least 2 characters.';
    }

    if ($prepared['scientific_name'] === '' || strlen($prepared['scientific_name']) < 5) {
        $localErrors[] = 'Scientific name is required and must be at least 5 characters.';
    }

    if ($prepared['scientific_name'] !== '' && !preg_match('/^[A-Za-z][A-Za-z\-.]+\s+[A-Za-z][A-Za-z\-.]+(?:\s+[A-Za-z\-.]+)*$/', $prepared['scientific_name'])) {
        $localErrors[] = 'Scientific name must follow botanical format (e.g., Genus species).';
    }

    if ($prepared['leaf_retention_type'] !== '' && !in_array($prepared['leaf_retention_type'], $leafRetentionOptions, true)) {
        $localErrors[] = 'Leaf retention type is invalid.';
    }

    if ($prepared['canopy_shape'] !== '' && !in_array($prepared['canopy_shape'], $canopyShapeOptions, true)) {
        $localErrors[] = 'Canopy shape is invalid.';
    }

    if ($prepared['climatic_zone'] !== '' && !in_array($prepared['climatic_zone'], $climaticZoneOptions, true)) {
        $localErrors[] = 'Climatic zone is invalid.';
    }

    if ($prepared['transplant_sensitivity'] !== '' && !in_array($prepared['transplant_sensitivity'], $transplantSensitivityOptions, true)) {
        $localErrors[] = 'Transplant sensitivity is invalid.';
    }

    if ($prepared['training_pruning_frequency'] !== '' && !in_array($prepared['training_pruning_frequency'], $trainingPruningOptions, true)) {
        $localErrors[] = 'Training & pruning frequency is invalid.';
    }

    $matureHeight = parseDecimal($prepared['mature_height_m']);
    $matureSpread = parseDecimal($prepared['mature_spread_m']);
    $tempMin = parseDecimal($prepared['temperature_min_c']);
    $tempMax = parseDecimal($prepared['temperature_max_c']);

    if ($prepared['mature_height_m'] !== '' && $matureHeight === null) {
        $localErrors[] = 'Mature height must be numeric.';
    }
    if ($prepared['mature_spread_m'] !== '' && $matureSpread === null) {
        $localErrors[] = 'Mature spread must be numeric.';
    }

    if ($matureHeight !== null && ($matureHeight < 0 || $matureHeight > 150)) {
        $localErrors[] = 'Mature height should be between 0 and 150 meters.';
    }
    if ($matureSpread !== null && ($matureSpread < 0 || $matureSpread > 150)) {
        $localErrors[] = 'Mature spread should be between 0 and 150 meters.';
    }

    if ($prepared['temperature_min_c'] !== '' && $tempMin === null) {
        $localErrors[] = 'Temperature min must be numeric.';
    }
    if ($prepared['temperature_max_c'] !== '' && $tempMax === null) {
        $localErrors[] = 'Temperature max must be numeric.';
    }

    if (($tempMin === null) xor ($tempMax === null)) {
        $localErrors[] = 'Both temperature min and max should be filled together.';
    }

    if ($tempMin !== null && $tempMax !== null) {
        if ($tempMin > $tempMax) {
            $localErrors[] = 'Temperature range is invalid (min cannot be greater than max).';
        }
        if ($tempMin < -50 || $tempMax > 70) {
            $localErrors[] = 'Temperature values must be within practical range (-50 to 70 C).';
        }
    }

    $duplicateId = null;
    if ($prepared['scientific_name'] !== '' && $prepared['main_category_id'] > 0) {
        $duplicateId = findDuplicatePlantId($pdo, $prepared['scientific_name'], $prepared['main_category_id'], $excludePlantId);
    }
    if ($duplicateId !== null) {
        $localErrors[] = 'Duplicate check failed: another plant with same scientific name already exists in this main category (ID ' . $duplicateId . ').';
    }

    $imageUrlsRaw = $prepared['image_urls'];
    if ($imageUrlsRaw !== '') {
        $imageUrlsRaw = str_replace(['|', ';'], "\n", $imageUrlsRaw);
    }
    $imageUrls = parseImageUrls($imageUrlsRaw);
    foreach ($imageUrls as $url) {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $localErrors[] = 'Invalid image URL: ' . $url;
        }
    }

    $payload = [
        'primary_category_id' => $prepared['primary_category_id'],
        'main_category_id' => $prepared['main_category_id'],
        'common_names' => $prepared['common_names'],
        'scientific_name' => $prepared['scientific_name'],
        'plant_type' => $prepared['plant_type'] !== '' ? $prepared['plant_type'] : null,
        'leaf_retention_type' => $prepared['leaf_retention_type'] !== '' ? $prepared['leaf_retention_type'] : null,
        'growth_habit' => csvFromArray($prepared['growth_habit']),
        'growth_rate' => $prepared['growth_rate'] !== '' ? $prepared['growth_rate'] : null,
        'mature_height_m' => $matureHeight,
        'mature_spread_m' => $matureSpread,
        'canopy_shape' => $prepared['canopy_shape'] !== '' ? $prepared['canopy_shape'] : null,
        'foliage_details' => $prepared['foliage_details'] !== '' ? $prepared['foliage_details'] : null,
        'native_region' => $prepared['native_region'] !== '' ? $prepared['native_region'] : null,
        'climatic_zone' => $prepared['climatic_zone'] !== '' ? $prepared['climatic_zone'] : null,
        'climatic_adaptability' => csvFromArray($prepared['climatic_adaptability']),
        'sunlight_requirement' => csvFromArray($prepared['sunlight_requirement']),
        'temperature_min_c' => $tempMin,
        'temperature_max_c' => $tempMax,
        'water_requirement' => $prepared['water_requirement'] !== '' ? $prepared['water_requirement'] : null,
        'wind_requirement' => $prepared['wind_requirement'] !== '' ? $prepared['wind_requirement'] : null,
        'soil_type' => $prepared['soil_type'] !== '' ? $prepared['soil_type'] : null,
        'primary_uses' => $prepared['primary_uses'] !== '' ? $prepared['primary_uses'] : null,
        'planting_months' => $prepared['planting_months'] !== '' ? $prepared['planting_months'] : null,
        'transplant_sensitivity' => $prepared['transplant_sensitivity'] !== '' ? $prepared['transplant_sensitivity'] : null,
        'common_pest_disease' => $prepared['common_pest_disease'] !== '' ? $prepared['common_pest_disease'] : null,
        'training_pruning_frequency' => $prepared['training_pruning_frequency'] !== '' ? $prepared['training_pruning_frequency'] : null,
        'fertilizer_schedule' => $prepared['fertilizer_schedule'] !== '' ? $prepared['fertilizer_schedule'] : null,
        'special_tags' => $prepared['special_tags'] !== '' ? $prepared['special_tags'] : null,
        'description' => $prepared['description'] !== '' ? $prepared['description'] : null,
    ];

    return [$localErrors, $prepared, $payload, $imageUrls];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '');
    if (!$csrfValid) {
        setFlash('error', 'Session expired. Please retry.');
        header('Location: add-plant.php');
        exit;
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'plant_delete') {
        $deleteId = (int) ($_POST['plant_id'] ?? 0);
        if ($deleteId <= 0) {
            setFlash('error', 'Invalid plant selected for deletion.');
            header('Location: plants.php#list');
            exit;
        }

        try {
            $imageStmt = $pdo->prepare('SELECT image_path FROM plant_images WHERE plant_id = :plant_id AND image_type = "upload"');
            $imageStmt->execute(['plant_id' => $deleteId]);
            $uploadPaths = $imageStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

            $pdo->beginTransaction();
            $deleteStmt = $pdo->prepare('DELETE FROM plants WHERE id = :id');
            $deleteStmt->execute(['id' => $deleteId]);

            if ($deleteStmt->rowCount() === 0) {
                $pdo->rollBack();
                setFlash('error', 'Plant record not found.');
                header('Location: plants.php#list');
                exit;
            }

            $pdo->commit();

            foreach ($uploadPaths as $relativePath) {
                $fullPath = __DIR__ . '/' . $relativePath;
                if (is_file($fullPath)) {
                    @unlink($fullPath);
                }
            }

            setFlash('success', 'Plant deleted successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            setFlash('error', 'Failed to delete plant record.');
        }

        header('Location: plants.php#list');
        exit;
    }

    if ($action === 'save_preset') {
        $presetName = trim((string) ($_POST['preset_name'] ?? ''));
        if ($presetName === '') {
            setFlash('error', 'Preset name is required.');
            header('Location: plants.php#list');
            exit;
        }

        $presetFilters = normalizePlantFilters($_POST, $primaryCategoryIds, $mainCategoryLookup, $climaticZoneOptions, $sunlightOptions);
        $presetFilters['page'] = 1;

        try {
            $stmt = $pdo->prepare('INSERT INTO search_presets (name, filters_json) VALUES (:name, :filters_json)');
            $stmt->execute([
                'name' => $presetName,
                'filters_json' => json_encode($presetFilters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            setFlash('success', 'Search preset saved.');
        } catch (Throwable $e) {
            setFlash('error', 'Could not save preset.');
        }

        header('Location: plants.php#list');
        exit;
    }

    if ($action === 'delete_preset') {
        $presetId = (int) ($_POST['preset_id'] ?? 0);
        if ($presetId <= 0) {
            setFlash('error', 'Select a preset to delete.');
            header('Location: plants.php#list');
            exit;
        }

        $stmt = $pdo->prepare('DELETE FROM search_presets WHERE id = :id');
        $stmt->execute(['id' => $presetId]);
        setFlash('success', 'Preset deleted.');
        header('Location: plants.php#list');
        exit;
    }

    if ($action === 'bulk_import') {
        $importFile = $_FILES['import_file'] ?? null;

        if (!$importFile || !isset($importFile['tmp_name']) || !is_uploaded_file($importFile['tmp_name'])) {
            setFlash('error', 'Choose a CSV or XLSX file to import.');
            header('Location: plants.php#import-tools');
            exit;
        }

        $extension = strtolower(pathinfo((string) ($importFile['name'] ?? ''), PATHINFO_EXTENSION));

        if (!in_array($extension, ['csv', 'xlsx'], true)) {
            setFlash('error', 'Unsupported import format. Use CSV or XLSX.');
            header('Location: plants.php#import-tools');
            exit;
        }

        try {
            $rows = readTabularRows($importFile['tmp_name'], $extension);
        } catch (Throwable $e) {
            setFlash('error', 'Import failed: ' . $e->getMessage());
            header('Location: plants.php#import-tools');
            exit;
        }

        if (count($rows) < 2) {
            setFlash('error', 'Import file must include header row and at least one data row.');
            header('Location: plants.php#import-tools');
            exit;
        }

        $rawHeader = $rows[0];
        $header = array_map(static fn ($value) => normalizeImportHeader((string) $value), $rawHeader);

        $rowsInserted = 0;
        $rowErrors = [];

        for ($r = 1; $r < count($rows); $r++) {
            $rawRow = $rows[$r];
            $rowNumber = $r + 1;

            $assoc = [];
            foreach ($header as $index => $columnKey) {
                if ($columnKey === '') {
                    continue;
                }
                $assoc[$columnKey] = trim((string) ($rawRow[$index] ?? ''));
            }

            $nonEmpty = array_filter($assoc, static fn ($value) => $value !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $field = static function (array $data, array $aliases): string {
                foreach ($aliases as $alias) {
                    if (isset($data[$alias]) && trim((string) $data[$alias]) !== '') {
                        return trim((string) $data[$alias]);
                    }
                }
                return '';
            };

            $primaryRaw = $field($assoc, ['primary_category_id', 'primary_category', 'primary_category_name']);
            $mainRaw = $field($assoc, ['main_category_id', 'main_category', 'main_category_name']);

            $primaryId = 0;
            if ($primaryRaw !== '') {
                if (ctype_digit($primaryRaw)) {
                    $primaryId = (int) $primaryRaw;
                } else {
                    $primaryId = $primaryByName[strtolower($primaryRaw)] ?? 0;
                }
            }

            $mainId = 0;
            if ($mainRaw !== '') {
                if (ctype_digit($mainRaw)) {
                    $mainId = (int) $mainRaw;
                } elseif ($primaryId > 0) {
                    $mainId = $mainByPrimaryAndName[$primaryId . '|' . strtolower($mainRaw)] ?? 0;
                }

                if ($mainId === 0) {
                    $mainId = $mainByName[strtolower($mainRaw)] ?? 0;
                }
            }

            $rowInput = [
                'primary_category_id' => $primaryId,
                'main_category_id' => $mainId,
                'common_names' => $field($assoc, ['common_names', 'common_name']),
                'scientific_name' => $field($assoc, ['scientific_name']),
                'plant_type' => $field($assoc, ['plant_type']),
                'leaf_retention_type' => $field($assoc, ['leaf_retention_type']),
                'growth_habit' => $field($assoc, ['growth_habit']),
                'growth_rate' => $field($assoc, ['growth_rate']),
                'mature_height_m' => $field($assoc, ['mature_height_m']),
                'mature_spread_m' => $field($assoc, ['mature_spread_m']),
                'canopy_shape' => $field($assoc, ['canopy_shape']),
                'foliage_details' => $field($assoc, ['foliage_details']),
                'native_region' => $field($assoc, ['native_region']),
                'climatic_zone' => $field($assoc, ['climatic_zone']),
                'climatic_adaptability' => $field($assoc, ['climatic_adaptability']),
                'sunlight_requirement' => $field($assoc, ['sunlight_requirement']),
                'temperature_min_c' => $field($assoc, ['temperature_min_c']),
                'temperature_max_c' => $field($assoc, ['temperature_max_c']),
                'water_requirement' => $field($assoc, ['water_requirement']),
                'wind_requirement' => $field($assoc, ['wind_requirement']),
                'soil_type' => $field($assoc, ['soil_type']),
                'primary_uses' => $field($assoc, ['primary_uses']),
                'planting_months' => $field($assoc, ['planting_months']),
                'transplant_sensitivity' => $field($assoc, ['transplant_sensitivity']),
                'common_pest_disease' => $field($assoc, ['common_pest_disease', 'common_pest_disease']),
                'training_pruning_frequency' => $field($assoc, ['training_pruning_frequency']),
                'fertilizer_schedule' => $field($assoc, ['fertilizer_schedule']),
                'special_tags' => $field($assoc, ['special_tags']),
                'description' => $field($assoc, ['description']),
                'image_urls' => $field($assoc, ['image_urls', 'images']),
            ];

            [$rowValidationErrors, $rowPrepared, $rowPayload, $rowImageUrls] = $validatePlantInput($rowInput, 0);

            if ($rowValidationErrors !== []) {
                $rowErrors[] = [
                    'row' => $rowNumber,
                    'message' => implode(' | ', $rowValidationErrors),
                ];
                continue;
            }

            try {
                $pdo->beginTransaction();

                $insertStmt = $pdo->prepare($plantInsertSql);
                $insertStmt->execute($rowPayload);
                $plantId = (int) $pdo->lastInsertId();

                $insertImageStmt = $pdo->prepare(
                    'INSERT INTO plant_images (plant_id, image_path, image_type, is_cover, sort_order)
                     VALUES (:plant_id, :image_path, :image_type, :is_cover, :sort_order)'
                );

                $sortOrder = 1;
                $coverSet = false;
                foreach ($rowImageUrls as $url) {
                    $isCover = $coverSet ? 0 : 1;
                    $insertImageStmt->execute([
                        'plant_id' => $plantId,
                        'image_path' => $url,
                        'image_type' => 'url',
                        'is_cover' => $isCover,
                        'sort_order' => $sortOrder,
                    ]);
                    $coverSet = true;
                    $sortOrder++;
                }

                normalizePlantImageSort($pdo, $plantId);
                ensurePlantImageCover($pdo, $plantId);
                regeneratePlantTasks($pdo, $plantId);

                $pdo->commit();
                $rowsInserted++;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $rowErrors[] = [
                    'row' => $rowNumber,
                    'message' => 'Database insert failed: ' . $e->getMessage(),
                ];
            }
        }

        $errorFile = null;
        if ($rowErrors !== []) {
            $errorFileName = 'import_errors_' . date('Ymd_His') . '.csv';
            $errorFilePath = __DIR__ . '/uploads/' . $errorFileName;
            $handle = fopen($errorFilePath, 'wb');
            if ($handle !== false) {
                fputcsv($handle, ['row_number', 'error_message']);
                foreach ($rowErrors as $errorRow) {
                    fputcsv($handle, [$errorRow['row'], $errorRow['message']]);
                }
                fclose($handle);
                $errorFile = 'uploads/' . $errorFileName;
            }
        }

        $_SESSION['import_report'] = [
            'inserted' => $rowsInserted,
            'error_count' => count($rowErrors),
            'error_file' => $errorFile,
            'errors' => array_slice($rowErrors, 0, 10),
        ];

        setFlash('success', 'Import finished. Inserted: ' . $rowsInserted . ', Errors: ' . count($rowErrors));
        header('Location: plants.php#import-tools');
        exit;
    }

    if ($action === 'plant_save') {
        $form['id'] = (int) ($_POST['plant_id'] ?? 0);
        $form['replace_images'] = isset($_POST['replace_images']);

        $fieldsToCopy = [
            'primary_category_id', 'main_category_id', 'common_names', 'scientific_name', 'plant_type', 'leaf_retention_type',
            'growth_rate', 'mature_height_m', 'mature_spread_m', 'canopy_shape', 'foliage_details', 'native_region',
            'climatic_zone', 'temperature_min_c', 'temperature_max_c', 'water_requirement', 'wind_requirement',
            'soil_type', 'primary_uses', 'planting_months', 'transplant_sensitivity', 'common_pest_disease',
            'training_pruning_frequency', 'fertilizer_schedule', 'special_tags', 'description', 'image_urls'
        ];

        foreach ($fieldsToCopy as $fieldName) {
            $form[$fieldName] = trim((string) ($_POST[$fieldName] ?? ''));
        }

        $form['growth_habit'] = normalizeMulti($_POST['growth_habit'] ?? [], $growthHabitOptions);
        $form['climatic_adaptability'] = normalizeMulti($_POST['climatic_adaptability'] ?? [], $climaticAdaptabilityOptions);
        $form['sunlight_requirement'] = normalizeMulti($_POST['sunlight_requirement'] ?? [], $sunlightOptions);

        [$validationErrors, $prepared, $payload, $imageUrls] = $validatePlantInput($form, $form['id']);
        $errors = array_merge($errors, $validationErrors);

        $uploadFiles = $_FILES['images'] ?? null;
        $hasUploadAttempt = false;
        if (is_array($uploadFiles) && is_array($uploadFiles['error'] ?? null)) {
            foreach ($uploadFiles['error'] as $uploadError) {
                if ((int) $uploadError !== UPLOAD_ERR_NO_FILE) {
                    $hasUploadAttempt = true;
                    break;
                }
            }
        }

        if ($errors === []) {
            $existingUploadPathsToDelete = [];
            $newUploadPaths = [];

            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
            ];

            $uploadDir = __DIR__ . '/uploads';
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
                $errors[] = 'Unable to create uploads directory.';
            }

            if ($errors === []) {
                try {
                    $pdo->beginTransaction();

                    $plantId = (int) $form['id'];

                    if ($plantId > 0) {
                        $payload['id'] = $plantId;
                        $updateStmt = $pdo->prepare($plantUpdateSql);
                        $updateStmt->execute($payload);

                        if ($updateStmt->rowCount() === 0) {
                            $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM plants WHERE id = :id');
                            $existsStmt->execute(['id' => $plantId]);
                            if ((int) $existsStmt->fetchColumn() === 0) {
                                throw new RuntimeException('Plant not found for update.');
                            }
                        }
                    } else {
                        $insertStmt = $pdo->prepare($plantInsertSql);
                        $insertStmt->execute($payload);
                        $plantId = (int) $pdo->lastInsertId();
                    }

                    if ($form['replace_images'] && $form['id'] > 0) {
                        $oldImagesStmt = $pdo->prepare('SELECT image_path FROM plant_images WHERE plant_id = :plant_id AND image_type = "upload"');
                        $oldImagesStmt->execute(['plant_id' => $plantId]);
                        $existingUploadPathsToDelete = $oldImagesStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

                        $clearImagesStmt = $pdo->prepare('DELETE FROM plant_images WHERE plant_id = :plant_id');
                        $clearImagesStmt->execute(['plant_id' => $plantId]);
                    }

                    $coverCountStmt = $pdo->prepare('SELECT COUNT(*) FROM plant_images WHERE plant_id = :plant_id AND is_cover = 1');
                    $coverCountStmt->execute(['plant_id' => $plantId]);
                    $coverSet = (int) $coverCountStmt->fetchColumn() > 0;
                    $sortOrder = getNextPlantImageSortOrder($pdo, $plantId);

                    $insertImageStmt = $pdo->prepare(
                        'INSERT INTO plant_images (plant_id, image_path, image_type, is_cover, sort_order)
                         VALUES (:plant_id, :image_path, :image_type, :is_cover, :sort_order)'
                    );

                    foreach ($imageUrls as $url) {
                        $isCover = $coverSet ? 0 : 1;
                        $insertImageStmt->execute([
                            'plant_id' => $plantId,
                            'image_path' => $url,
                            'image_type' => 'url',
                            'is_cover' => $isCover,
                            'sort_order' => $sortOrder,
                        ]);
                        $sortOrder++;
                        if ($isCover === 1) {
                            $coverSet = true;
                        }
                    }

                    if ($hasUploadAttempt && is_array($uploadFiles['error'] ?? null)) {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);

                        foreach ($uploadFiles['error'] as $index => $uploadError) {
                            $uploadError = (int) $uploadError;
                            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                                continue;
                            }

                            if ($uploadError !== UPLOAD_ERR_OK) {
                                throw new RuntimeException('One or more image uploads failed.');
                            }

                            $tmpName = $uploadFiles['tmp_name'][$index] ?? '';
                            $originalName = $uploadFiles['name'][$index] ?? 'image';

                            if (!is_uploaded_file($tmpName)) {
                                throw new RuntimeException('Invalid uploaded file detected.');
                            }

                            $mimeType = $finfo->file($tmpName);
                            if ($mimeType === false || !isset($allowedMimes[$mimeType])) {
                                throw new RuntimeException('Unsupported image type: ' . (string) $originalName);
                            }

                            $extension = $allowedMimes[$mimeType];
                            $fileName = sprintf('plant_%d_%s.%s', $plantId, bin2hex(random_bytes(8)), $extension);
                            $relativePath = 'uploads/' . $fileName;
                            $targetPath = __DIR__ . '/' . $relativePath;

                            if (!move_uploaded_file($tmpName, $targetPath)) {
                                throw new RuntimeException('Could not move uploaded image to uploads folder.');
                            }

                            $newUploadPaths[] = $relativePath;

                            $isCover = $coverSet ? 0 : 1;
                            $insertImageStmt->execute([
                                'plant_id' => $plantId,
                                'image_path' => $relativePath,
                                'image_type' => 'upload',
                                'is_cover' => $isCover,
                                'sort_order' => $sortOrder,
                            ]);
                            $sortOrder++;
                            if ($isCover === 1) {
                                $coverSet = true;
                            }
                        }
                    }

                    normalizePlantImageSort($pdo, $plantId);
                    ensurePlantImageCover($pdo, $plantId);
                    regeneratePlantTasks($pdo, $plantId);

                    $pdo->commit();

                    foreach ($existingUploadPathsToDelete as $relativePath) {
                        $fullPath = __DIR__ . '/' . $relativePath;
                        if (is_file($fullPath)) {
                            @unlink($fullPath);
                        }
                    }

                    setFlash('success', $form['id'] > 0 ? 'Plant updated successfully.' : 'Plant added successfully.');
                    header('Location: plants.php#list');
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    foreach ($newUploadPaths as $relativePath) {
                        $fullPath = __DIR__ . '/' . $relativePath;
                        if (is_file($fullPath)) {
                            @unlink($fullPath);
                        }
                    }

                    $errors[] = 'Could not save plant record. ' . $e->getMessage();
                }
            }
        }

        if ($form['id'] > 0) {
            $imagesStmt = $pdo->prepare('SELECT id, image_path, image_type, is_cover, sort_order FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
            $imagesStmt->execute(['plant_id' => $form['id']]);
            $form['existing_images'] = $imagesStmt->fetchAll();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (($_POST['action'] ?? '') !== 'plant_save' && (int) $form['id'] === 0)) {
    $editId = (int) ($_GET['edit'] ?? 0);
    if ($editId > 0) {
        $editStmt = $pdo->prepare('SELECT * FROM plants WHERE id = :id');
        $editStmt->execute(['id' => $editId]);
        $editPlant = $editStmt->fetch();

        if ($editPlant) {
            $form['id'] = (int) $editPlant['id'];
            $form['primary_category_id'] = (string) $editPlant['primary_category_id'];
            $form['main_category_id'] = (string) $editPlant['main_category_id'];
            $form['common_names'] = (string) $editPlant['common_names'];
            $form['scientific_name'] = (string) $editPlant['scientific_name'];
            $form['plant_type'] = (string) ($editPlant['plant_type'] ?? '');
            $form['leaf_retention_type'] = (string) ($editPlant['leaf_retention_type'] ?? '');
            $form['growth_habit'] = arrayFromCsv($editPlant['growth_habit']);
            $form['growth_rate'] = (string) ($editPlant['growth_rate'] ?? '');
            $form['mature_height_m'] = $editPlant['mature_height_m'] !== null ? (string) $editPlant['mature_height_m'] : '';
            $form['mature_spread_m'] = $editPlant['mature_spread_m'] !== null ? (string) $editPlant['mature_spread_m'] : '';
            $form['canopy_shape'] = (string) ($editPlant['canopy_shape'] ?? '');
            $form['foliage_details'] = (string) ($editPlant['foliage_details'] ?? '');
            $form['native_region'] = (string) ($editPlant['native_region'] ?? '');
            $form['climatic_zone'] = (string) ($editPlant['climatic_zone'] ?? '');
            $form['climatic_adaptability'] = arrayFromCsv($editPlant['climatic_adaptability']);
            $form['sunlight_requirement'] = arrayFromCsv($editPlant['sunlight_requirement']);
            $form['temperature_min_c'] = $editPlant['temperature_min_c'] !== null ? (string) $editPlant['temperature_min_c'] : '';
            $form['temperature_max_c'] = $editPlant['temperature_max_c'] !== null ? (string) $editPlant['temperature_max_c'] : '';
            $form['water_requirement'] = (string) ($editPlant['water_requirement'] ?? '');
            $form['wind_requirement'] = (string) ($editPlant['wind_requirement'] ?? '');
            $form['soil_type'] = (string) ($editPlant['soil_type'] ?? '');
            $form['primary_uses'] = (string) ($editPlant['primary_uses'] ?? '');
            $form['planting_months'] = (string) ($editPlant['planting_months'] ?? '');
            $form['transplant_sensitivity'] = (string) ($editPlant['transplant_sensitivity'] ?? '');
            $form['common_pest_disease'] = (string) ($editPlant['common_pest_disease'] ?? '');
            $form['training_pruning_frequency'] = (string) ($editPlant['training_pruning_frequency'] ?? '');
            $form['fertilizer_schedule'] = (string) ($editPlant['fertilizer_schedule'] ?? '');
            $form['special_tags'] = (string) ($editPlant['special_tags'] ?? '');
            $form['description'] = (string) ($editPlant['description'] ?? '');

            $imagesStmt = $pdo->prepare('SELECT id, image_path, image_type, is_cover, sort_order FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
            $imagesStmt->execute(['plant_id' => $editId]);
            $form['existing_images'] = $imagesStmt->fetchAll();
        }
    }
}

$presets = $pdo->query('SELECT id, name, filters_json, created_at FROM search_presets ORDER BY created_at DESC')->fetchAll();
$presetLookup = [];
foreach ($presets as $preset) {
    $presetLookup[(int) $preset['id']] = $preset;
}

$selectedPresetId = max(0, (int) ($_GET['preset_id'] ?? 0));
$rawFilterInput = $_GET;
if ($selectedPresetId > 0 && isset($presetLookup[$selectedPresetId])) {
    $presetFilters = json_decode((string) $presetLookup[$selectedPresetId]['filters_json'], true);
    if (is_array($presetFilters)) {
        $rawFilterInput = array_merge($presetFilters, $rawFilterInput);
    }
}

$filters = normalizePlantFilters($rawFilterInput, $primaryCategoryIds, $mainCategoryLookup, $climaticZoneOptions, $sunlightOptions);
$filters['preset_id'] = $selectedPresetId;

$whereParams = [];
$whereSql = buildPlantFilterSql($filters, $whereParams);

$countSql = 'SELECT COUNT(*)
             FROM plants p
             JOIN primary_categories pc ON pc.id = p.primary_category_id
             JOIN main_categories mc ON mc.id = p.main_category_id' . $whereSql;
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($whereParams);
$totalRows = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $filters['per_page']));
$currentPage = min($filters['page'], $totalPages);
$offset = ($currentPage - 1) * $filters['per_page'];

$sortColumns = [
    'updated_at' => 'p.updated_at',
    'common_names' => 'p.common_names',
    'scientific_name' => 'p.scientific_name',
    'mature_height_m' => 'p.mature_height_m',
    'created_at' => 'p.created_at',
];
$sortColumn = $sortColumns[$filters['sort_by']] ?? 'p.updated_at';

$listSql = 'SELECT
    p.*,
    pc.name AS primary_category_name,
    mc.name AS main_category_name,
    (
        SELECT image_path
        FROM plant_images pi
        WHERE pi.plant_id = p.id
        ORDER BY pi.is_cover DESC, pi.sort_order ASC, pi.id ASC
        LIMIT 1
    ) AS thumbnail,
    (
        SELECT COUNT(*)
        FROM plant_images pi
        WHERE pi.plant_id = p.id
    ) AS image_count
FROM plants p
JOIN primary_categories pc ON pc.id = p.primary_category_id
JOIN main_categories mc ON mc.id = p.main_category_id' .
$whereSql .
' ORDER BY ' . $sortColumn . ' ' . $filters['sort_dir'] . ', p.id DESC
  LIMIT ' . (int) $filters['per_page'] . ' OFFSET ' . (int) $offset;

$listStmt = $pdo->prepare($listSql);
$listStmt->execute($whereParams);
$plants = $listStmt->fetchAll();

$flash = getFlash();
$isEditing = (int) $form['id'] > 0;
$activeFilters = (
    $filters['q'] !== ''
    || $filters['search_primary_category_id'] > 0
    || $filters['search_main_category_id'] > 0
    || $filters['climatic_zone_filter'] !== ''
    || $filters['sunlight_filter'] !== ''
    || $filters['height_min_filter'] !== ''
    || $filters['height_max_filter'] !== ''
    || $filters['pests_filter'] !== ''
    || $filters['tags_filter'] !== ''
);

$baseQuery = $filters;
$queryBuilder = static function (array $overrides) use ($baseQuery): string {
    $query = array_merge($baseQuery, $overrides);
    if (($query['preset_id'] ?? 0) <= 0) {
        unset($query['preset_id']);
    }

    foreach (['q', 'climatic_zone_filter', 'sunlight_filter', 'height_min_filter', 'height_max_filter', 'pests_filter', 'tags_filter'] as $key) {
        if (isset($query[$key]) && trim((string) $query[$key]) === '') {
            unset($query[$key]);
        }
    }

    foreach (['search_primary_category_id', 'search_main_category_id'] as $key) {
        if (isset($query[$key]) && (int) $query[$key] <= 0) {
            unset($query[$key]);
        }
    }

    if (($query['page'] ?? 1) <= 1) {
        unset($query['page']);
    }

    return http_build_query($query);
};

$exportQuery = $filters;
$exportQuery['page'] = 1;
$exportQuery['per_page'] = 2000;
unset($exportQuery['preset_id']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Add Plant | Plant Dictionary</title>
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body>
    <?php renderTopNav('add-plant'); ?>

    <main class="page-grid one-col">
        <section class="card full-span" id="form">
            <div class="card-header">
                <h2><?php echo $isEditing ? 'Edit Plant' : 'Add New Plant'; ?></h2>
                <p>Manage complete plant details, validation, images, and task scheduling data.</p>
            </div>
            <div class="form-actions section-toolbar">
                <a class="btn btn-secondary btn-small" href="plants.php#list">Back to Plant Explorer</a>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?php echo e($flash['type']); ?>"><?php echo e($flash['message']); ?></div>
            <?php endif; ?>

            <?php if ($errors !== []): ?>
                <div class="alert alert-error">
                    <strong>Please fix the following:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo e($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" id="plantForm" class="plant-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="action" value="plant_save">
                <input type="hidden" name="plant_id" value="<?php echo e((string) $form['id']); ?>">

                <div class="grid grid-2">
                    <label class="field">
                        <span>Primary Category *</span>
                        <select name="primary_category_id" id="primaryCategory" required>
                            <option value="">Select</option>
                            <?php foreach ($primaryCategories as $category): ?>
                                <option value="<?php echo e((string) $category['id']); ?>" <?php echo ((string) $category['id'] === (string) $form['primary_category_id']) ? 'selected' : ''; ?>>
                                    <?php echo e($category['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span>Main Category *</span>
                        <select name="main_category_id" id="mainCategory" required>
                            <option value="">Select</option>
                        </select>
                    </label>

                    <label class="field">
                        <span>Common Name(s) *</span>
                        <input type="text" name="common_names" value="<?php echo e($form['common_names']); ?>" placeholder="Duranta erecta, Golden dewdrop" required>
                    </label>

                    <label class="field">
                        <span>Scientific Name *</span>
                        <input type="text" name="scientific_name" value="<?php echo e($form['scientific_name']); ?>" required>
                    </label>

                    <label class="field">
                        <span>Plant Type</span>
                        <input type="text" name="plant_type" value="<?php echo e($form['plant_type']); ?>">
                    </label>

                    <label class="field">
                        <span>Leaf Retention Type</span>
                        <select name="leaf_retention_type">
                            <option value="">Select</option>
                            <?php foreach ($leafRetentionOptions as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo ($form['leaf_retention_type'] === $option) ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <div class="field">
                    <span>Growth Habit</span>
                    <div class="multi-grid">
                        <?php foreach ($growthHabitOptions as $option): ?>
                            <label class="check-pill">
                                <input type="checkbox" name="growth_habit[]" value="<?php echo e($option); ?>" <?php echo in_array($option, $form['growth_habit'], true) ? 'checked' : ''; ?>>
                                <span><?php echo e($option); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="grid grid-3">
                    <label class="field">
                        <span>Growth Rate</span>
                        <input type="text" name="growth_rate" value="<?php echo e($form['growth_rate']); ?>">
                    </label>

                    <label class="field">
                        <span>Mature Height (m)</span>
                        <input type="number" step="0.01" min="0" name="mature_height_m" value="<?php echo e($form['mature_height_m']); ?>">
                    </label>

                    <label class="field">
                        <span>Mature Spread (m)</span>
                        <input type="number" step="0.01" min="0" name="mature_spread_m" value="<?php echo e($form['mature_spread_m']); ?>">
                    </label>

                    <label class="field">
                        <span>Canopy Shape</span>
                        <select name="canopy_shape">
                            <option value="">Select</option>
                            <?php foreach ($canopyShapeOptions as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo ($form['canopy_shape'] === $option) ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span>Native Region</span>
                        <input type="text" name="native_region" value="<?php echo e($form['native_region']); ?>">
                    </label>

                    <label class="field">
                        <span>Climatic Zone</span>
                        <select name="climatic_zone">
                            <option value="">Select</option>
                            <?php foreach ($climaticZoneOptions as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo ($form['climatic_zone'] === $option) ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <label class="field">
                    <span>Foliage Details</span>
                    <textarea name="foliage_details" rows="3"><?php echo e($form['foliage_details']); ?></textarea>
                </label>

                <div class="field">
                    <span>Climatic Adaptability</span>
                    <div class="multi-grid">
                        <?php foreach ($climaticAdaptabilityOptions as $option): ?>
                            <label class="check-pill">
                                <input type="checkbox" name="climatic_adaptability[]" value="<?php echo e($option); ?>" <?php echo in_array($option, $form['climatic_adaptability'], true) ? 'checked' : ''; ?>>
                                <span><?php echo e($option); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="field">
                    <span>Sunlight Requirement</span>
                    <div class="multi-grid">
                        <?php foreach ($sunlightOptions as $option): ?>
                            <label class="check-pill">
                                <input type="checkbox" name="sunlight_requirement[]" value="<?php echo e($option); ?>" <?php echo in_array($option, $form['sunlight_requirement'], true) ? 'checked' : ''; ?>>
                                <span><?php echo e($option); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="grid grid-3">
                    <label class="field">
                        <span>Temperature Min (C)</span>
                        <input type="number" step="0.1" name="temperature_min_c" id="tempMin" value="<?php echo e($form['temperature_min_c']); ?>">
                    </label>

                    <label class="field">
                        <span>Temperature Max (C)</span>
                        <input type="number" step="0.1" name="temperature_max_c" id="tempMax" value="<?php echo e($form['temperature_max_c']); ?>">
                    </label>

                    <label class="field">
                        <span>Water Requirement</span>
                        <input type="text" name="water_requirement" value="<?php echo e($form['water_requirement']); ?>">
                    </label>

                    <label class="field">
                        <span>Wind Requirement</span>
                        <input type="text" name="wind_requirement" value="<?php echo e($form['wind_requirement']); ?>">
                    </label>

                    <label class="field">
                        <span>Soil Type</span>
                        <input type="text" name="soil_type" value="<?php echo e($form['soil_type']); ?>">
                    </label>

                    <label class="field">
                        <span>Planting Months</span>
                        <input type="text" name="planting_months" value="<?php echo e($form['planting_months']); ?>" placeholder="e.g., July-September">
                    </label>

                    <label class="field">
                        <span>Transplant Sensitivity</span>
                        <select name="transplant_sensitivity">
                            <option value="">Select</option>
                            <?php foreach ($transplantSensitivityOptions as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo ($form['transplant_sensitivity'] === $option) ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span>Training &amp; Pruning Frequency</span>
                        <select name="training_pruning_frequency">
                            <option value="">Select</option>
                            <?php foreach ($trainingPruningOptions as $option): ?>
                                <option value="<?php echo e($option); ?>" <?php echo ($form['training_pruning_frequency'] === $option) ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="field">
                        <span>Special Tags</span>
                        <input type="text" name="special_tags" value="<?php echo e($form['special_tags']); ?>" placeholder="Medicinal, Fragrant, Low Maintenance">
                    </label>
                </div>

                <label class="field">
                    <span>Primary Uses</span>
                    <textarea name="primary_uses" rows="3"><?php echo e($form['primary_uses']); ?></textarea>
                </label>

                <label class="field">
                    <span>Common Pest &amp; Disease</span>
                    <textarea name="common_pest_disease" rows="3"><?php echo e($form['common_pest_disease']); ?></textarea>
                </label>

                <label class="field">
                    <span>Fertilizer Schedule</span>
                    <textarea name="fertilizer_schedule" rows="3"><?php echo e($form['fertilizer_schedule']); ?></textarea>
                </label>

                <label class="field">
                    <span>Description</span>
                    <textarea name="description" rows="4"><?php echo e($form['description']); ?></textarea>
                </label>

                <div class="grid grid-2">
                    <label class="field">
                        <span>Image URL(s)</span>
                        <textarea name="image_urls" rows="4" placeholder="One URL per line or separated by |"><?php echo e($form['image_urls']); ?></textarea>
                    </label>

                    <label class="field">
                        <span>Upload Image(s)</span>
                        <input type="file" name="images[]" accept="image/*" multiple>
                        <small>Supported: JPG, PNG, GIF, WEBP. You can upload multiple files at once.</small>
                        <?php if ($isEditing): ?>
                            <label class="inline-check">
                                <input type="checkbox" name="replace_images" value="1" <?php echo $form['replace_images'] ? 'checked' : ''; ?>>
                                <span>Replace existing images</span>
                            </label>
                        <?php endif; ?>
                    </label>
                </div>

                <?php if ($form['existing_images'] !== []): ?>
                    <div class="field">
                        <span>Existing Images (<?php echo count($form['existing_images']); ?>)</span>
                        <div class="existing-images">
                            <?php foreach ($form['existing_images'] as $image): ?>
                                <img src="<?php echo e($image['image_path']); ?>" alt="Plant image">
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary"><?php echo $isEditing ? 'Update Plant' : 'Save Plant'; ?></button>
                    <?php if ($isEditing): ?>
                        <a class="btn btn-secondary" href="add-plant.php">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </main>

    <script>
        window.PlantApp = {
            mainCategoriesByPrimary: <?php echo json_encode($mainCategoriesByPrimary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
            selectedMainCategoryId: <?php echo json_encode((string) $form['main_category_id']); ?>,
            searchMainCategoryId: ""
        };
    </script>
    <script src="assets/app.js"></script>
</body>
</html>
