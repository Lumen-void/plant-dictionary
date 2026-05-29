<?php
declare(strict_types=1);

require __DIR__ . '/includes/helpers.php';
ensureCsrfToken();

$options = getPlantOptions();
$climaticZoneOptions = $options['climaticZoneOptions'];
$sunlightOptions = $options['sunlightOptions'];

[$primaryCategories, $mainCategoriesRows, $primaryCategoryIds, $mainCategoryLookup] = loadCategoryData($pdo);

$filters = normalizePlantFilters($_GET, $primaryCategoryIds, $mainCategoryLookup, $climaticZoneOptions, $sunlightOptions);
$filters['page'] = 1;
$filters['per_page'] = 5000;

$format = strtolower(trim((string) ($_GET['format'] ?? 'csv')));
if (!in_array($format, ['csv', 'pdf'], true)) {
    http_response_code(400);
    exit('Invalid export format.');
}

$whereParams = [];
$whereSql = buildPlantFilterSql($filters, $whereParams);

$sortColumns = [
    'updated_at' => 'p.updated_at',
    'common_names' => 'p.common_names',
    'scientific_name' => 'p.scientific_name',
    'mature_height_m' => 'p.mature_height_m',
    'created_at' => 'p.created_at',
];
$sortColumn = $sortColumns[$filters['sort_by']] ?? 'p.updated_at';

$sql = 'SELECT
    p.id,
    p.common_names,
    p.scientific_name,
    pc.name AS primary_category_name,
    mc.name AS main_category_name,
    p.plant_type,
    p.climatic_zone,
    p.sunlight_requirement,
    p.mature_height_m,
    p.water_requirement,
    p.soil_type,
    p.common_pest_disease,
    p.special_tags,
    p.training_pruning_frequency,
    p.fertilizer_schedule,
    p.updated_at,
    (
        SELECT COUNT(*)
        FROM plant_images pi
        WHERE pi.plant_id = p.id
    ) AS image_count
FROM plants p
JOIN primary_categories pc ON pc.id = p.primary_category_id
JOIN main_categories mc ON mc.id = p.main_category_id' .
$whereSql .
' ORDER BY ' . $sortColumn . ' ' . $filters['sort_dir'] . ', p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($whereParams);
$rows = $stmt->fetchAll();

$columns = [
    'id' => 'ID',
    'common_names' => 'Common Names',
    'scientific_name' => 'Scientific Name',
    'primary_category_name' => 'Primary Category',
    'main_category_name' => 'Main Category',
    'plant_type' => 'Plant Type',
    'climatic_zone' => 'Climatic Zone',
    'sunlight_requirement' => 'Sunlight',
    'mature_height_m' => 'Mature Height',
    'water_requirement' => 'Water Requirement',
    'soil_type' => 'Soil Type',
    'common_pest_disease' => 'Pests & Diseases',
    'special_tags' => 'Tags',
    'training_pruning_frequency' => 'Pruning Frequency',
    'fertilizer_schedule' => 'Fertilizer Schedule',
    'image_count' => 'Image Count',
    'updated_at' => 'Updated At',
];

$fileStamp = date('Ymd_His');

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plants_export_' . $fileStamp . '.csv"');

    $output = fopen('php://output', 'wb');
    fputcsv($output, array_values($columns));

    foreach ($rows as $row) {
        $line = [];
        foreach ($columns as $key => $_label) {
            $line[] = (string) ($row[$key] ?? '');
        }
        fputcsv($output, $line);
    }

    fclose($output);
    exit;
}

$lines = [];
$lines[] = 'Plant Dictionary Export';
$lines[] = 'Generated: ' . date('d M Y H:i:s');
$lines[] = 'Total Records: ' . count($rows);
$lines[] = str_repeat('-', 100);

foreach ($rows as $row) {
    $lines[] = 'ID: ' . (string) $row['id'] . ' | ' . (string) $row['common_names'] . ' | ' . (string) $row['scientific_name'];
    $lines[] = 'Category: ' . (string) $row['primary_category_name'] . ' / ' . (string) $row['main_category_name'];
    $lines[] = 'Climate: ' . (string) ($row['climatic_zone'] ?? '-') . ' | Sunlight: ' . (string) ($row['sunlight_requirement'] ?? '-') . ' | Height: ' . (string) ($row['mature_height_m'] ?? '-');
    $lines[] = 'Tags: ' . (string) ($row['special_tags'] ?? '-') . ' | Images: ' . (string) ($row['image_count'] ?? 0);
    $lines[] = 'Updated: ' . (string) $row['updated_at'];
    $lines[] = str_repeat('-', 100);
}

$pdf = buildSimplePdf($lines, 'Plant Export');

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="plants_export_' . $fileStamp . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
exit;
