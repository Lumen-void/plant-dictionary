CREATE DATABASE IF NOT EXISTS plant_dictionary
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE plant_dictionary;

DROP TABLE IF EXISTS plant_tasks;
DROP TABLE IF EXISTS search_presets;
DROP TABLE IF EXISTS plant_images;
DROP TABLE IF EXISTS plants;
DROP TABLE IF EXISTS main_categories;
DROP TABLE IF EXISTS primary_categories;

CREATE TABLE primary_categories (
  id TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE main_categories (
  id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  primary_category_id TINYINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  UNIQUE KEY uk_main_categories (primary_category_id, name),
  CONSTRAINT fk_main_primary_category
    FOREIGN KEY (primary_category_id)
    REFERENCES primary_categories(id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE plants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  primary_category_id TINYINT UNSIGNED NOT NULL,
  main_category_id SMALLINT UNSIGNED NOT NULL,
  common_names VARCHAR(255) NOT NULL,
  scientific_name VARCHAR(255) NOT NULL,
  plant_type VARCHAR(120) DEFAULT NULL,
  leaf_retention_type ENUM('Evergreen', 'Deciduous', 'Semi-deciduous') DEFAULT NULL,
  growth_habit VARCHAR(120) DEFAULT NULL,
  growth_rate VARCHAR(120) DEFAULT NULL,
  mature_height_m DECIMAL(5,2) DEFAULT NULL,
  mature_spread_m DECIMAL(5,2) DEFAULT NULL,
  canopy_shape ENUM('Round', 'Columnar', 'Spreading') DEFAULT NULL,
  foliage_details TEXT,
  native_region VARCHAR(180) DEFAULT NULL,
  climatic_zone ENUM('Tropical', 'Sub-Tropical', 'Arid', 'Semi-Arid', 'Temperate', 'Continental', 'Mediterranean', 'Highland') DEFAULT NULL,
  climatic_adaptability VARCHAR(255) DEFAULT NULL,
  sunlight_requirement VARCHAR(120) DEFAULT NULL,
  temperature_min_c DECIMAL(5,2) DEFAULT NULL,
  temperature_max_c DECIMAL(5,2) DEFAULT NULL,
  water_requirement VARCHAR(120) DEFAULT NULL,
  wind_requirement VARCHAR(120) DEFAULT NULL,
  soil_type VARCHAR(255) DEFAULT NULL,
  primary_uses TEXT,
  planting_months VARCHAR(255) DEFAULT NULL,
  transplant_sensitivity ENUM('Low', 'Medium', 'High') DEFAULT NULL,
  common_pest_disease TEXT,
  training_pruning_frequency ENUM('Monthly', 'Quarterly', 'Annual', 'Supportive Season') DEFAULT NULL,
  fertilizer_schedule TEXT,
  special_tags VARCHAR(255) DEFAULT NULL,
  description TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_plants_primary (primary_category_id),
  INDEX idx_plants_main (main_category_id),
  INDEX idx_plants_scientific (scientific_name),
  INDEX idx_plants_common (common_names(150)),
  INDEX idx_plants_climatic_zone (climatic_zone),
  INDEX idx_plants_sunlight (sunlight_requirement),
  INDEX idx_plants_special_tags (special_tags),
  INDEX idx_plants_updated_at (updated_at),
  INDEX idx_plants_height (mature_height_m),
  INDEX idx_plants_pruning_freq (training_pruning_frequency),
  CONSTRAINT fk_plants_primary_category
    FOREIGN KEY (primary_category_id)
    REFERENCES primary_categories(id)
    ON DELETE RESTRICT,
  CONSTRAINT fk_plants_main_category
    FOREIGN KEY (main_category_id)
    REFERENCES main_categories(id)
    ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE plant_images (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plant_id INT UNSIGNED NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  image_type ENUM('upload', 'url') NOT NULL DEFAULT 'upload',
  is_cover TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_plant_images_plant (plant_id),
  INDEX idx_plant_images_cover_sort (plant_id, is_cover, sort_order, id),
  CONSTRAINT fk_plant_images_plant
    FOREIGN KEY (plant_id)
    REFERENCES plants(id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE search_presets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  filters_json TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_search_presets_name (name)
) ENGINE=InnoDB;

CREATE TABLE plant_tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plant_id INT UNSIGNED NOT NULL,
  task_type ENUM('pruning', 'fertilizer') NOT NULL,
  task_label VARCHAR(255) NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('pending', 'done') NOT NULL DEFAULT 'pending',
  source_text VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_plant_tasks_due (due_date, status),
  INDEX idx_plant_tasks_plant (plant_id, status),
  CONSTRAINT fk_plant_tasks_plant
    FOREIGN KEY (plant_id)
    REFERENCES plants(id)
    ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO primary_categories (name)
VALUES
  ('Outdoor Plants'),
  ('Indoor Plants');

INSERT INTO main_categories (primary_category_id, name)
VALUES
  (1, 'Trees'),
  (1, 'Palms & Cycads'),
  (1, 'Shrubs'),
  (1, 'Climbers'),
  (1, 'Creepers'),
  (1, 'Ground covers'),
  (1, 'Lawns & Turf Grass'),
  (1, 'Herbaceous Plants (Soft & Seasonal Plants)'),
  (1, 'Succulents & Cacti'),
  (1, 'Aquatic & Marsh Plants'),
  (2, 'Foliage Indoor Plants'),
  (2, 'Indoor Palms'),
  (2, 'Flowering Indoor Plants'),
  (2, 'Succulents & Mini Cacti'),
  (2, 'Hanging & Trailing Indoor Plants');
