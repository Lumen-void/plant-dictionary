<?php
declare(strict_types=1);

require __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function apiResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apiError(string $message, int $status = 400, array $extra = []): void
{
    apiResponse(array_merge(['ok' => false, 'error' => $message], $extra), $status);
}

function apiSuccess(array $data = [], int $status = 200): void
{
    apiResponse(['ok' => true] + $data, $status);
}

function apiJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        apiError('Invalid JSON body.', 422);
    }

    return $decoded;
}

$pathRaw = (string) ($_GET['path'] ?? ($_SERVER['PATH_INFO'] ?? ''));
$pathRaw = trim($pathRaw, '/');
$segments = $pathRaw === '' ? [] : explode('/', $pathRaw);

if ($segments === [] && isset($_GET['resource'])) {
    $segments[] = trim((string) $_GET['resource']);
    if (isset($_GET['id'])) {
        $segments[] = (string) ((int) $_GET['id']);
    }
}

$resource = $segments[0] ?? '';
$id = isset($segments[1]) ? (int) $segments[1] : 0;
$method = $_SERVER['REQUEST_METHOD'];

$options = getPlantOptions();
$climaticZoneOptions = $options['climaticZoneOptions'];
$sunlightOptions = $options['sunlightOptions'];

[$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup] = loadCategoryData($pdo);

if ($resource === '' || $resource === 'index') {
    apiSuccess([
        'message' => 'Plant Dictionary API',
        'endpoints' => [
            'GET /api/plants',
            'GET /api/plants/{id}',
            'POST /api/plants',
            'PATCH /api/plants/{id}',
            'DELETE /api/plants/{id}',
            'GET /api/categories',
            'POST /api/categories',
            'PATCH /api/categories/{id}',
            'DELETE /api/categories/{id}?type=primary|main',
            'GET /api/images?plant_id={id}',
            'POST /api/images',
            'PATCH /api/images/{id}',
            'DELETE /api/images/{id}',
        ],
    ]);
}

if ($resource === 'plants') {
    if ($method === 'GET' && $id <= 0) {
        $filters = normalizePlantFilters($_GET, $primaryCategoryIds, $mainCategoryLookup, $climaticZoneOptions, $sunlightOptions);

        $whereParams = [];
        $whereSql = buildPlantFilterSql($filters, $whereParams);

        $countSql = 'SELECT COUNT(*)
                     FROM plants p
                     JOIN primary_categories pc ON pc.id = p.primary_category_id
                     JOIN main_categories mc ON mc.id = p.main_category_id' . $whereSql;
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($whereParams);
        $total = (int) $countStmt->fetchColumn();

        $sortColumns = [
            'updated_at' => 'p.updated_at',
            'common_names' => 'p.common_names',
            'scientific_name' => 'p.scientific_name',
            'mature_height_m' => 'p.mature_height_m',
            'created_at' => 'p.created_at',
        ];
        $sortColumn = $sortColumns[$filters['sort_by']] ?? 'p.updated_at';

        $page = max(1, $filters['page']);
        $perPage = $filters['per_page'];
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT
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
                  LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($whereParams);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $quality = calculatePlantCompleteness($row, (int) ($row['image_count'] ?? 0));
            $row['quality'] = $quality;
        }
        unset($row);

        apiSuccess([
            'data' => $rows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ]);
    }

    if ($method === 'GET' && $id > 0) {
        $stmt = $pdo->prepare(
            'SELECT
                p.*,
                pc.name AS primary_category_name,
                mc.name AS main_category_name
             FROM plants p
             JOIN primary_categories pc ON pc.id = p.primary_category_id
             JOIN main_categories mc ON mc.id = p.main_category_id
             WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $plant = $stmt->fetch();

        if (!$plant) {
            apiError('Plant not found.', 404);
        }

        $imagesStmt = $pdo->prepare('SELECT id, image_path, image_type, is_cover, sort_order FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
        $imagesStmt->execute(['plant_id' => $id]);
        $images = $imagesStmt->fetchAll();

        $quality = calculatePlantCompleteness($plant, count($images));

        apiSuccess([
            'data' => [
                'plant' => $plant,
                'images' => $images,
                'quality' => $quality,
            ],
        ]);
    }

    if ($method === 'POST') {
        $body = apiJsonBody();

        $required = ['primary_category_id', 'main_category_id', 'common_names', 'scientific_name'];
        foreach ($required as $field) {
            if (!isset($body[$field]) || trim((string) $body[$field]) === '') {
                apiError('Missing required field: ' . $field, 422);
            }
        }

        $primaryId = (int) $body['primary_category_id'];
        $mainId = (int) $body['main_category_id'];
        if (!in_array($primaryId, $primaryCategoryIds, true)) {
            apiError('Invalid primary_category_id.', 422);
        }
        if (!isset($mainCategoryLookup[$mainId])) {
            apiError('Invalid main_category_id.', 422);
        }
        if ($mainCategoryLookup[$mainId] !== $primaryId) {
            apiError('Main category does not belong to selected primary category.', 422);
        }

        $duplicateId = findDuplicatePlantId($pdo, trim((string) $body['scientific_name']), $mainId, 0);
        if ($duplicateId !== null) {
            apiError('Duplicate plant exists with same scientific_name and main_category_id.', 409, ['duplicate_id' => $duplicateId]);
        }

        $payload = [
            'primary_category_id' => $primaryId,
            'main_category_id' => $mainId,
            'common_names' => trim((string) $body['common_names']),
            'scientific_name' => trim((string) $body['scientific_name']),
            'plant_type' => $body['plant_type'] ?? null,
            'leaf_retention_type' => $body['leaf_retention_type'] ?? null,
            'growth_habit' => is_array($body['growth_habit'] ?? null) ? csvFromArray($body['growth_habit']) : ($body['growth_habit'] ?? null),
            'growth_rate' => $body['growth_rate'] ?? null,
            'mature_height_m' => isset($body['mature_height_m']) && $body['mature_height_m'] !== '' ? (float) $body['mature_height_m'] : null,
            'mature_spread_m' => isset($body['mature_spread_m']) && $body['mature_spread_m'] !== '' ? (float) $body['mature_spread_m'] : null,
            'canopy_shape' => $body['canopy_shape'] ?? null,
            'foliage_details' => $body['foliage_details'] ?? null,
            'native_region' => $body['native_region'] ?? null,
            'climatic_zone' => $body['climatic_zone'] ?? null,
            'climatic_adaptability' => is_array($body['climatic_adaptability'] ?? null) ? csvFromArray($body['climatic_adaptability']) : ($body['climatic_adaptability'] ?? null),
            'sunlight_requirement' => is_array($body['sunlight_requirement'] ?? null) ? csvFromArray($body['sunlight_requirement']) : ($body['sunlight_requirement'] ?? null),
            'temperature_min_c' => isset($body['temperature_min_c']) && $body['temperature_min_c'] !== '' ? (float) $body['temperature_min_c'] : null,
            'temperature_max_c' => isset($body['temperature_max_c']) && $body['temperature_max_c'] !== '' ? (float) $body['temperature_max_c'] : null,
            'water_requirement' => $body['water_requirement'] ?? null,
            'wind_requirement' => $body['wind_requirement'] ?? null,
            'soil_type' => $body['soil_type'] ?? null,
            'primary_uses' => $body['primary_uses'] ?? null,
            'planting_months' => $body['planting_months'] ?? null,
            'transplant_sensitivity' => $body['transplant_sensitivity'] ?? null,
            'common_pest_disease' => $body['common_pest_disease'] ?? null,
            'training_pruning_frequency' => $body['training_pruning_frequency'] ?? null,
            'fertilizer_schedule' => $body['fertilizer_schedule'] ?? null,
            'special_tags' => $body['special_tags'] ?? null,
            'description' => $body['description'] ?? null,
        ];

        $pdo->beginTransaction();

        $insertSql = 'INSERT INTO plants (
            primary_category_id, main_category_id, common_names, scientific_name, plant_type, leaf_retention_type,
            growth_habit, growth_rate, mature_height_m, mature_spread_m, canopy_shape, foliage_details, native_region,
            climatic_zone, climatic_adaptability, sunlight_requirement, temperature_min_c, temperature_max_c,
            water_requirement, wind_requirement, soil_type, primary_uses, planting_months, transplant_sensitivity,
            common_pest_disease, training_pruning_frequency, fertilizer_schedule, special_tags, description
        ) VALUES (
            :primary_category_id, :main_category_id, :common_names, :scientific_name, :plant_type, :leaf_retention_type,
            :growth_habit, :growth_rate, :mature_height_m, :mature_spread_m, :canopy_shape, :foliage_details, :native_region,
            :climatic_zone, :climatic_adaptability, :sunlight_requirement, :temperature_min_c, :temperature_max_c,
            :water_requirement, :wind_requirement, :soil_type, :primary_uses, :planting_months, :transplant_sensitivity,
            :common_pest_disease, :training_pruning_frequency, :fertilizer_schedule, :special_tags, :description
        )';

        $insertStmt = $pdo->prepare($insertSql);
        $insertStmt->execute($payload);
        $plantId = (int) $pdo->lastInsertId();

        $imageUrls = $body['image_urls'] ?? [];
        if (is_string($imageUrls)) {
            $imageUrls = parseImageUrls(str_replace(['|', ';'], "\n", $imageUrls));
        }
        if (!is_array($imageUrls)) {
            $imageUrls = [];
        }

        if ($imageUrls !== []) {
            $insertImageStmt = $pdo->prepare(
                'INSERT INTO plant_images (plant_id, image_path, image_type, is_cover, sort_order)
                 VALUES (:plant_id, :image_path, "url", :is_cover, :sort_order)'
            );
            $sortOrder = 1;
            foreach ($imageUrls as $index => $url) {
                if (!filter_var((string) $url, FILTER_VALIDATE_URL)) {
                    continue;
                }
                $insertImageStmt->execute([
                    'plant_id' => $plantId,
                    'image_path' => (string) $url,
                    'is_cover' => $index === 0 ? 1 : 0,
                    'sort_order' => $sortOrder,
                ]);
                $sortOrder++;
            }
        }

        normalizePlantImageSort($pdo, $plantId);
        ensurePlantImageCover($pdo, $plantId);
        regeneratePlantTasks($pdo, $plantId);
        $pdo->commit();

        apiSuccess(['data' => ['id' => $plantId]], 201);
    }

    if (in_array($method, ['PATCH', 'PUT'], true) && $id > 0) {
        $currentStmt = $pdo->prepare('SELECT * FROM plants WHERE id = :id');
        $currentStmt->execute(['id' => $id]);
        $current = $currentStmt->fetch();
        if (!$current) {
            apiError('Plant not found.', 404);
        }

        $body = apiJsonBody();

        $merged = array_merge($current, $body);
        $primaryId = (int) $merged['primary_category_id'];
        $mainId = (int) $merged['main_category_id'];

        if (!in_array($primaryId, $primaryCategoryIds, true)) {
            apiError('Invalid primary_category_id.', 422);
        }
        if (!isset($mainCategoryLookup[$mainId])) {
            apiError('Invalid main_category_id.', 422);
        }
        if ($mainCategoryLookup[$mainId] !== $primaryId) {
            apiError('Main category does not belong to selected primary category.', 422);
        }

        $duplicateId = findDuplicatePlantId($pdo, trim((string) $merged['scientific_name']), $mainId, $id);
        if ($duplicateId !== null) {
            apiError('Duplicate plant exists with same scientific_name and main_category_id.', 409, ['duplicate_id' => $duplicateId]);
        }

        $payload = [
            'id' => $id,
            'primary_category_id' => $primaryId,
            'main_category_id' => $mainId,
            'common_names' => trim((string) $merged['common_names']),
            'scientific_name' => trim((string) $merged['scientific_name']),
            'plant_type' => $merged['plant_type'] ?? null,
            'leaf_retention_type' => $merged['leaf_retention_type'] ?? null,
            'growth_habit' => is_array($merged['growth_habit'] ?? null) ? csvFromArray($merged['growth_habit']) : ($merged['growth_habit'] ?? null),
            'growth_rate' => $merged['growth_rate'] ?? null,
            'mature_height_m' => isset($merged['mature_height_m']) && $merged['mature_height_m'] !== '' ? (float) $merged['mature_height_m'] : null,
            'mature_spread_m' => isset($merged['mature_spread_m']) && $merged['mature_spread_m'] !== '' ? (float) $merged['mature_spread_m'] : null,
            'canopy_shape' => $merged['canopy_shape'] ?? null,
            'foliage_details' => $merged['foliage_details'] ?? null,
            'native_region' => $merged['native_region'] ?? null,
            'climatic_zone' => $merged['climatic_zone'] ?? null,
            'climatic_adaptability' => is_array($merged['climatic_adaptability'] ?? null) ? csvFromArray($merged['climatic_adaptability']) : ($merged['climatic_adaptability'] ?? null),
            'sunlight_requirement' => is_array($merged['sunlight_requirement'] ?? null) ? csvFromArray($merged['sunlight_requirement']) : ($merged['sunlight_requirement'] ?? null),
            'temperature_min_c' => isset($merged['temperature_min_c']) && $merged['temperature_min_c'] !== '' ? (float) $merged['temperature_min_c'] : null,
            'temperature_max_c' => isset($merged['temperature_max_c']) && $merged['temperature_max_c'] !== '' ? (float) $merged['temperature_max_c'] : null,
            'water_requirement' => $merged['water_requirement'] ?? null,
            'wind_requirement' => $merged['wind_requirement'] ?? null,
            'soil_type' => $merged['soil_type'] ?? null,
            'primary_uses' => $merged['primary_uses'] ?? null,
            'planting_months' => $merged['planting_months'] ?? null,
            'transplant_sensitivity' => $merged['transplant_sensitivity'] ?? null,
            'common_pest_disease' => $merged['common_pest_disease'] ?? null,
            'training_pruning_frequency' => $merged['training_pruning_frequency'] ?? null,
            'fertilizer_schedule' => $merged['fertilizer_schedule'] ?? null,
            'special_tags' => $merged['special_tags'] ?? null,
            'description' => $merged['description'] ?? null,
        ];

        $updateSql = 'UPDATE plants SET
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

        $pdo->beginTransaction();
        $updateStmt = $pdo->prepare($updateSql);
        $updateStmt->execute($payload);

        if (isset($body['append_image_urls'])) {
            $urls = $body['append_image_urls'];
            if (is_string($urls)) {
                $urls = parseImageUrls(str_replace(['|', ';'], "\n", $urls));
            }
            if (is_array($urls)) {
                $insertImageStmt = $pdo->prepare(
                    'INSERT INTO plant_images (plant_id, image_path, image_type, is_cover, sort_order)
                     VALUES (:plant_id, :image_path, "url", :is_cover, :sort_order)'
                );

                $sortOrder = getNextPlantImageSortOrder($pdo, $id);
                $coverStmt = $pdo->prepare('SELECT COUNT(*) FROM plant_images WHERE plant_id = :plant_id AND is_cover = 1');
                $coverStmt->execute(['plant_id' => $id]);
                $coverSet = (int) $coverStmt->fetchColumn() > 0;

                foreach ($urls as $url) {
                    if (!filter_var((string) $url, FILTER_VALIDATE_URL)) {
                        continue;
                    }
                    $isCover = $coverSet ? 0 : 1;
                    $insertImageStmt->execute([
                        'plant_id' => $id,
                        'image_path' => (string) $url,
                        'is_cover' => $isCover,
                        'sort_order' => $sortOrder,
                    ]);
                    $sortOrder++;
                    if ($isCover === 1) {
                        $coverSet = true;
                    }
                }
            }
        }

        normalizePlantImageSort($pdo, $id);
        ensurePlantImageCover($pdo, $id);
        regeneratePlantTasks($pdo, $id);
        $pdo->commit();

        apiSuccess(['data' => ['id' => $id]]);
    }

    if ($method === 'DELETE' && $id > 0) {
        $imageStmt = $pdo->prepare('SELECT image_path FROM plant_images WHERE plant_id = :plant_id AND image_type = "upload"');
        $imageStmt->execute(['plant_id' => $id]);
        $uploadPaths = $imageStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $stmt = $pdo->prepare('DELETE FROM plants WHERE id = :id');
        $stmt->execute(['id' => $id]);

        if ($stmt->rowCount() === 0) {
            apiError('Plant not found.', 404);
        }

        foreach ($uploadPaths as $path) {
            $fullPath = dirname(__DIR__) . '/' . $path;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        apiSuccess(['message' => 'Plant deleted.']);
    }

    apiError('Unsupported plants operation.', 405);
}

if ($resource === 'categories') {
    $type = trim((string) ($_GET['type'] ?? ''));

    if ($method === 'GET') {
        apiSuccess([
            'data' => [
                'primary_categories' => $primaryCategories,
                'main_categories' => $mainCategoriesRows,
            ],
        ]);
    }

    $body = apiJsonBody();

    if ($method === 'POST') {
        $categoryType = trim((string) ($body['type'] ?? $type));
        if ($categoryType === 'primary') {
            $name = trim((string) ($body['name'] ?? ''));
            if ($name === '') {
                apiError('Primary category name is required.', 422);
            }
            $stmt = $pdo->prepare('INSERT INTO primary_categories (name) VALUES (:name)');
            $stmt->execute(['name' => $name]);
            apiSuccess(['data' => ['id' => (int) $pdo->lastInsertId()]], 201);
        }

        if ($categoryType === 'main') {
            $name = trim((string) ($body['name'] ?? ''));
            $primaryId = (int) ($body['primary_category_id'] ?? 0);
            if ($name === '' || !in_array($primaryId, $primaryCategoryIds, true)) {
                apiError('Main category requires valid name and primary_category_id.', 422);
            }
            $stmt = $pdo->prepare('INSERT INTO main_categories (primary_category_id, name) VALUES (:primary_category_id, :name)');
            $stmt->execute([
                'primary_category_id' => $primaryId,
                'name' => $name,
            ]);
            apiSuccess(['data' => ['id' => (int) $pdo->lastInsertId()]], 201);
        }

        apiError('Invalid category type.', 422);
    }

    if (in_array($method, ['PATCH', 'PUT'], true) && $id > 0) {
        $categoryType = trim((string) ($body['type'] ?? $type));

        if ($categoryType === 'primary') {
            $name = trim((string) ($body['name'] ?? ''));
            if ($name === '') {
                apiError('Primary category name is required.', 422);
            }
            $stmt = $pdo->prepare('UPDATE primary_categories SET name = :name WHERE id = :id');
            $stmt->execute([
                'name' => $name,
                'id' => $id,
            ]);
            apiSuccess(['message' => 'Primary category updated.']);
        }

        if ($categoryType === 'main') {
            $name = trim((string) ($body['name'] ?? ''));
            $primaryId = (int) ($body['primary_category_id'] ?? 0);
            if ($name === '' || !in_array($primaryId, $primaryCategoryIds, true)) {
                apiError('Main category requires valid name and primary_category_id.', 422);
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare('UPDATE main_categories SET name = :name, primary_category_id = :primary_category_id WHERE id = :id');
            $stmt->execute([
                'name' => $name,
                'primary_category_id' => $primaryId,
                'id' => $id,
            ]);

            $syncStmt = $pdo->prepare('UPDATE plants SET primary_category_id = :primary_category_id WHERE main_category_id = :main_category_id');
            $syncStmt->execute([
                'primary_category_id' => $primaryId,
                'main_category_id' => $id,
            ]);
            $pdo->commit();

            apiSuccess(['message' => 'Main category updated.']);
        }

        apiError('Invalid category type.', 422);
    }

    if ($method === 'DELETE' && $id > 0) {
        $categoryType = trim((string) ($_GET['type'] ?? $type));
        if ($categoryType === 'primary') {
            $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM plants WHERE primary_category_id = :id');
            $usageStmt->execute(['id' => $id]);
            if ((int) $usageStmt->fetchColumn() > 0) {
                apiError('Cannot delete primary category with linked plants.', 409);
            }

            $stmt = $pdo->prepare('DELETE FROM primary_categories WHERE id = :id');
            $stmt->execute(['id' => $id]);
            apiSuccess(['message' => 'Primary category deleted.']);
        }

        if ($categoryType === 'main') {
            $usageStmt = $pdo->prepare('SELECT COUNT(*) FROM plants WHERE main_category_id = :id');
            $usageStmt->execute(['id' => $id]);
            if ((int) $usageStmt->fetchColumn() > 0) {
                apiError('Cannot delete main category with linked plants.', 409);
            }

            $stmt = $pdo->prepare('DELETE FROM main_categories WHERE id = :id');
            $stmt->execute(['id' => $id]);
            apiSuccess(['message' => 'Main category deleted.']);
        }

        apiError('Specify type=primary or type=main for delete.', 422);
    }

    apiError('Unsupported categories operation.', 405);
}

if ($resource === 'images') {
    if ($method === 'GET') {
        $plantId = (int) ($_GET['plant_id'] ?? 0);
        if ($plantId <= 0) {
            apiError('plant_id is required.', 422);
        }

        $stmt = $pdo->prepare('SELECT id, plant_id, image_path, image_type, is_cover, sort_order FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
        $stmt->execute(['plant_id' => $plantId]);
        apiSuccess(['data' => $stmt->fetchAll()]);
    }

    if ($method === 'POST') {
        $body = apiJsonBody();
        $plantId = (int) ($body['plant_id'] ?? 0);
        $imagePath = trim((string) ($body['image_path'] ?? ''));
        $imageType = trim((string) ($body['image_type'] ?? 'url'));

        if ($plantId <= 0 || $imagePath === '') {
            apiError('plant_id and image_path are required.', 422);
        }

        if (!in_array($imageType, ['url', 'upload'], true)) {
            apiError('image_type must be url or upload.', 422);
        }

        if ($imageType === 'url' && !filter_var($imagePath, FILTER_VALIDATE_URL)) {
            apiError('image_path must be a valid URL for url type.', 422);
        }

        $sortOrder = getNextPlantImageSortOrder($pdo, $plantId);
        $coverStmt = $pdo->prepare('SELECT COUNT(*) FROM plant_images WHERE plant_id = :plant_id AND is_cover = 1');
        $coverStmt->execute(['plant_id' => $plantId]);
        $coverSet = (int) $coverStmt->fetchColumn() > 0;

        $stmt = $pdo->prepare(
            'INSERT INTO plant_images (plant_id, image_path, image_type, is_cover, sort_order)
             VALUES (:plant_id, :image_path, :image_type, :is_cover, :sort_order)'
        );
        $stmt->execute([
            'plant_id' => $plantId,
            'image_path' => $imagePath,
            'image_type' => $imageType,
            'is_cover' => !$coverSet ? 1 : 0,
            'sort_order' => $sortOrder,
        ]);

        normalizePlantImageSort($pdo, $plantId);
        ensurePlantImageCover($pdo, $plantId);

        apiSuccess(['data' => ['id' => (int) $pdo->lastInsertId()]], 201);
    }

    if (in_array($method, ['PATCH', 'PUT'], true) && $id > 0) {
        $body = apiJsonBody();
        $action = trim((string) ($body['action'] ?? ''));

        $imageStmt = $pdo->prepare('SELECT id, plant_id FROM plant_images WHERE id = :id');
        $imageStmt->execute(['id' => $id]);
        $image = $imageStmt->fetch();

        if (!$image) {
            apiError('Image not found.', 404);
        }

        $plantId = (int) $image['plant_id'];

        if ($action === 'set_cover') {
            $pdo->beginTransaction();
            $resetStmt = $pdo->prepare('UPDATE plant_images SET is_cover = 0 WHERE plant_id = :plant_id');
            $resetStmt->execute(['plant_id' => $plantId]);

            $coverStmt = $pdo->prepare('UPDATE plant_images SET is_cover = 1 WHERE id = :id');
            $coverStmt->execute(['id' => $id]);
            $pdo->commit();
            apiSuccess(['message' => 'Cover updated.']);
        }

        if (in_array($action, ['move_up', 'move_down'], true)) {
            $orderedStmt = $pdo->prepare('SELECT id FROM plant_images WHERE plant_id = :plant_id ORDER BY sort_order ASC, id ASC');
            $orderedStmt->execute(['plant_id' => $plantId]);
            $orderedIds = array_map('intval', $orderedStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

            $currentIndex = array_search($id, $orderedIds, true);
            if ($currentIndex === false) {
                apiError('Image not in plant gallery.', 404);
            }

            $targetIndex = $action === 'move_up' ? $currentIndex - 1 : $currentIndex + 1;
            if ($targetIndex >= 0 && $targetIndex < count($orderedIds)) {
                [$orderedIds[$currentIndex], $orderedIds[$targetIndex]] = [$orderedIds[$targetIndex], $orderedIds[$currentIndex]];

                $pdo->beginTransaction();
                $updateStmt = $pdo->prepare('UPDATE plant_images SET sort_order = :sort_order WHERE id = :id');
                foreach ($orderedIds as $index => $valueId) {
                    $updateStmt->execute([
                        'sort_order' => $index + 1,
                        'id' => $valueId,
                    ]);
                }
                ensurePlantImageCover($pdo, $plantId);
                $pdo->commit();
            }

            apiSuccess(['message' => 'Image order updated.']);
        }

        apiError('Unsupported image action.', 422);
    }

    if ($method === 'DELETE' && $id > 0) {
        $stmt = $pdo->prepare('SELECT id, plant_id, image_path, image_type FROM plant_images WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $image = $stmt->fetch();

        if (!$image) {
            apiError('Image not found.', 404);
        }

        $plantId = (int) $image['plant_id'];

        $deleteStmt = $pdo->prepare('DELETE FROM plant_images WHERE id = :id');
        $deleteStmt->execute(['id' => $id]);

        normalizePlantImageSort($pdo, $plantId);
        ensurePlantImageCover($pdo, $plantId);

        if ($image['image_type'] === 'upload') {
            $fullPath = dirname(__DIR__) . '/' . (string) $image['image_path'];
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }

        apiSuccess(['message' => 'Image deleted.']);
    }

    apiError('Unsupported images operation.', 405);
}

apiError('Unknown resource.', 404);
