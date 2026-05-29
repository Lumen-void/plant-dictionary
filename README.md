# Plant Dictionary Web Tool (PHP + MySQL)

A multi-page plant database manager built in:
- PHP (backend + CRUD + API)
- MySQL (database)
- CSS (responsive UI)
- JavaScript (dynamic dropdown behavior + validation)

## Pages
- `index.php` - Dashboard (stats, quick actions, latest updates)
- `dictionary.php` - Plant dictionary (browse all plants with search/alphabet filter)
- `plants.php` - Plant explorer (advanced search, pagination, presets, import/export, list management)
- `add-plant.php` - Add/Edit plant form
- `plant-view.php` - Single plant full profile (all details + full image gallery + image management)
- `categories.php` - Primary/main category management

## Core Files
- `includes/helpers.php` - shared helpers, migrations, validation helpers
- `export.php` - export filtered plant list to CSV or PDF
- `config.php` - MySQL connection settings
- `db.sql` - full schema + seed data
- `assets/styles.css` - styling
- `assets/app.js` - client-side behavior
- `uploads/` - uploaded plant images and import error CSVs
- `api/index.php` - REST API router
- `api/.htaccess` - API path rewrite support

## Setup (XAMPP)
1. Start Apache and MySQL in XAMPP.
2. Import `db.sql` using phpMyAdmin.
3. Update DB credentials in `config.php` if needed.
4. Ensure `uploads/` is writable by Apache.
5. Open:
   - Dashboard: `http://localhost/plant-dictionary/index.php`
   - Plant Dictionary: `http://localhost/plant-dictionary/dictionary.php`
   - Plant Explorer: `http://localhost/plant-dictionary/plants.php`
   - Add Plant: `http://localhost/plant-dictionary/add-plant.php`
   - Plant Detail: `http://localhost/plant-dictionary/plant-view.php?id=PLANT_ID`
   - Category Manager: `http://localhost/plant-dictionary/categories.php`

## Implemented Features

### 1) Single-image management in detail page
- Set cover image
- Delete one image
- Reorder gallery (move up/down)
- Supports multiple images per plant (upload + URL)

### 2) Bulk import/export
- Import from `.csv` and `.xlsx`
- Row-level validation with import error report
- Download import error CSV (`uploads/import_errors_*.csv`)
- Export current filtered result to CSV and PDF

### 3) Advanced search UX
- Full-text keyword search across plant fields
- Column filters:
  - climatic zone
  - sunlight
  - mature height range
  - pests keyword
  - tags keyword
- Category filters (primary + main)
- Sort + direction
- Server-side pagination
- Saved filter presets (save/apply/delete)

### 4) Data quality controls
- Duplicate check on save/import (`scientific_name + main_category`)
- Strong validation rules for numeric ranges and required values
- Completeness score badges on records and detail page
- Missing-field warning badges for incomplete records

### 5) Performance improvements
- Added indexes for high-use search/sort columns
- Added image cover/order index
- Server-side pagination for large datasets

### 6) API + mobile-app ready
REST endpoints (JSON):
- `GET /api/plants`
- `GET /api/plants/{id}`
- `POST /api/plants`
- `PATCH /api/plants/{id}`
- `DELETE /api/plants/{id}`
- `GET /api/categories`
- `POST /api/categories`
- `PATCH /api/categories/{id}`
- `DELETE /api/categories/{id}` (with `?type=primary|main`)
- `GET /api/images?plant_id={id}`
- `POST /api/images`
- `PATCH /api/images/{id}`
- `DELETE /api/images/{id}`

API base URL examples:
- `http://localhost/plant-dictionary/api/index.php/plants`
- `http://localhost/plant-dictionary/api/index.php?resource=plants`

## Notes
- Runtime-safe migrations are applied automatically from `includes/helpers.php` (adds newer tables/indexes/columns when missing).
- If importing existing old DB data, open the app once to auto-apply migrations.
