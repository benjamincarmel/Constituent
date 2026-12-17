-- =====================================================================
-- Constituent — database schema (MySQL 5.7+/8.x, MariaDB 10.3+)
-- ---------------------------------------------------------------------
-- {p} is replaced with the table prefix chosen in install.php.
-- Statements are separated by a semicolon at the end of a line; the
-- installer splits on that, so keep one statement per block.
--
-- EXTENDING: never edit this file to change a live install. Add a new
-- numbered file to database/migrations/ (e.g. 002_add_locations.sql)
-- using the same {p} placeholder. App\Migrator applies pending files
-- automatically and records the number in {p}settings.schema_version.
-- Bump SCHEMA_VERSION in src/core/Core.php (Migrator::SCHEMA_VERSION) when you add one.
--
-- Timestamps are stored in UTC ("Y-m-d H:i:s"); views convert to the
-- business timezone. Queries stay portable (no NOW()/DATE()) so the
-- app can also be exercised against SQLite in development.
-- =====================================================================

CREATE TABLE {p}settings (
  name  VARCHAR(64) NOT NULL PRIMARY KEY,
  value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A business = one small-business customer (tenant) of this instance.
CREATE TABLE {p}businesses (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                VARCHAR(160) NOT NULL,
  slug                VARCHAR(80)  NOT NULL UNIQUE,
  industry            VARCHAR(80)  NULL,
  website             VARCHAR(255) NULL,
  logo_path           VARCHAR(255) NULL,
  brand_color         VARCHAR(9)   NOT NULL DEFAULT '#5f8f6e',
  timezone            VARCHAR(64)  NOT NULL DEFAULT 'UTC',
  status              VARCHAR(16)  NOT NULL DEFAULT 'active',  -- active | suspended | pending
  max_surveys         INT          NOT NULL DEFAULT 0,          -- 0 = unlimited
  max_responses_month INT          NOT NULL DEFAULT 0,          -- 0 = unlimited
  max_members         INT          NOT NULL DEFAULT 0,          -- 0 = unlimited (team logins besides owner)
  alerts_enabled      TINYINT      NOT NULL DEFAULT 1,
  alert_email         VARCHAR(190) NULL,
  alert_threshold     TINYINT      NOT NULL DEFAULT 6,          -- NPS <= this triggers an alert
  alert_rating        TINYINT      NOT NULL DEFAULT 3,          -- 1–5 rating <= this triggers an alert
  slack_webhook       VARCHAR(255) NULL,                         -- Slack incoming-webhook URL for alerts
  discord_webhook     VARCHAR(255) NULL,                         -- Discord webhook URL for alerts
  webhook_url         VARCHAR(255) NULL,
  webhook_secret      VARCHAR(64)  NULL,
  review_url          VARCHAR(255) NULL,                         -- default public review link (Google, Yelp…)
  wall_enabled        TINYINT      NOT NULL DEFAULT 1,           -- public testimonial wall on/off
  admin_notes         TEXT         NULL,                         -- private notes for the instance admin
  created_at          DATETIME     NOT NULL,
  updated_at          DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- role: admin (instance super-user, business_id NULL) | owner | member
CREATE TABLE {p}users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id   INT UNSIGNED NULL,
  role          VARCHAR(16)  NOT NULL DEFAULT 'owner',
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  status        VARCHAR(16)  NOT NULL DEFAULT 'active',   -- active | suspended
  last_login_at DATETIME     NULL,
  created_at    DATETIME     NOT NULL,
  updated_at    DATETIME     NOT NULL,
  CONSTRAINT {p}fk_users_business FOREIGN KEY (business_id) REFERENCES {p}businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}surveys (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id       INT UNSIGNED NOT NULL,
  title             VARCHAR(190) NOT NULL,
  slug              VARCHAR(40)  NOT NULL UNIQUE,
  description       TEXT         NULL,
  status            VARCHAR(16)  NOT NULL DEFAULT 'draft',   -- draft | live | closed
  mode              VARCHAR(16)  NOT NULL DEFAULT 'steps',   -- steps (one question at a time) | classic
  theme_color       VARCHAR(9)   NULL,
  thank_you_title   VARCHAR(190) NULL,
  thank_you_message TEXT         NULL,
  redirect_url      VARCHAR(255) NULL,
  collect_contact   VARCHAR(16)  NOT NULL DEFAULT 'optional', -- off | optional | required
  ask_testimonial   TINYINT      NOT NULL DEFAULT 1,
  review_routing    TINYINT      NOT NULL DEFAULT 0,          -- happy customers get a public-review CTA
  review_url        VARCHAR(255) NULL,
  kiosk_reset       INT          NOT NULL DEFAULT 8,          -- seconds before a kiosk resets after submit
  response_count    INT          NOT NULL DEFAULT 0,
  last_response_at  DATETIME     NULL,
  created_at        DATETIME     NOT NULL,
  updated_at        DATETIME     NOT NULL,
  CONSTRAINT {p}fk_surveys_business FOREIGN KEY (business_id) REFERENCES {p}businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- type: see App\QuestionTypes for the registry (nps, csat, ces, rating, yes_no, single, multi, short_text, long_text, email, statement)
CREATE TABLE {p}questions (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  survey_id   INT UNSIGNED NOT NULL,
  type        VARCHAR(24)  NOT NULL,
  label       VARCHAR(500) NOT NULL,
  help_text   VARCHAR(500) NULL,
  required    TINYINT      NOT NULL DEFAULT 0,
  options     TEXT         NULL,              -- JSON array of choice strings
  show_min    INT          NULL,              -- conditional logic: only show when the survey's first score answer
  show_max    INT          NULL,              --   is between show_min and show_max (inclusive). NULL = always show.
  position    INT          NOT NULL DEFAULT 0,
  archived    TINYINT      NOT NULL DEFAULT 0, -- removed from the form but kept so old answers stay readable
  created_at  DATETIME     NOT NULL,
  CONSTRAINT {p}fk_questions_survey FOREIGN KEY (survey_id) REFERENCES {p}surveys(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per submitted feedback. Derived metrics (nps, rating, sentiment) are denormalised for fast insights.
CREATE TABLE {p}responses (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  survey_id           INT UNSIGNED NOT NULL,
  business_id         INT UNSIGNED NOT NULL,
  source              VARCHAR(80)  NULL,        -- ?src= tag, e.g. "table-4", "receipt", "instagram"
  customer_ref        VARCHAR(80)  NULL,        -- ?ref= order/visit/customer id from your POS, CRM or email tool
  meta                TEXT         NULL,        -- JSON of any other URL params, e.g. {"staff":"alex","location":"downtown"}
  channel             VARCHAR(16)  NOT NULL DEFAULT 'link', -- link | qr | embed | kiosk
  name                VARCHAR(120) NULL,
  email               VARCHAR(190) NULL,
  phone               VARCHAR(40)  NULL,
  consent_contact     TINYINT      NOT NULL DEFAULT 0,  -- customer asked for someone to reach out (follow-up)
  consent_testimonial TINYINT      NOT NULL DEFAULT 0,
  featured            TINYINT      NOT NULL DEFAULT 0,  -- shown on the testimonial wall
  quote               TEXT         NULL,               -- best free-text answer, used as testimonial
  nps                 TINYINT      NULL,
  rating              DECIMAL(4,2) NULL,               -- mean of rating/csat answers, 1–5
  sentiment           DECIMAL(5,3) NULL,               -- -1 … 1
  sentiment_label     VARCHAR(10)  NULL,               -- positive | neutral | negative
  status              VARCHAR(16)  NOT NULL DEFAULT 'new', -- new | progress | resolved | archived
  completed           TINYINT      NOT NULL DEFAULT 1,     -- 0 = one-click score captured, follow-up not yet submitted
  starred             TINYINT      NOT NULL DEFAULT 0,
  ip_hash             CHAR(64)     NULL,
  user_agent          VARCHAR(255) NULL,
  duration_sec        INT          NULL,
  created_at          DATETIME     NOT NULL,
  updated_at          DATETIME     NOT NULL,
  CONSTRAINT {p}fk_responses_survey FOREIGN KEY (survey_id) REFERENCES {p}surveys(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX {p}ix_responses_business ON {p}responses (business_id, created_at);
CREATE INDEX {p}ix_responses_survey ON {p}responses (survey_id, created_at);

CREATE TABLE {p}answers (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  response_id  INT UNSIGNED NOT NULL,
  question_id  INT UNSIGNED NOT NULL,
  value_text   TEXT         NULL,
  value_number DECIMAL(8,2) NULL,
  CONSTRAINT {p}fk_answers_response FOREIGN KEY (response_id) REFERENCES {p}responses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX {p}ix_answers_response ON {p}answers (response_id);
CREATE INDEX {p}ix_answers_question ON {p}answers (question_id);

-- Internal notes, customer replies and status changes on a response (the "activity" timeline).
CREATE TABLE {p}notes (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  response_id INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  kind        VARCHAR(16)  NOT NULL DEFAULT 'note',  -- note | reply | status
  body        TEXT         NOT NULL,
  created_at  DATETIME     NOT NULL,
  CONSTRAINT {p}fk_notes_response FOREIGN KEY (response_id) REFERENCES {p}responses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX {p}ix_notes_response ON {p}notes (response_id);

CREATE TABLE {p}tags (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  name        VARCHAR(40)  NOT NULL,
  color       VARCHAR(9)   NOT NULL DEFAULT '#5f8f6e',
  CONSTRAINT {p}fk_tags_business FOREIGN KEY (business_id) REFERENCES {p}businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}response_tags (
  response_id INT UNSIGNED NOT NULL,
  tag_id      INT UNSIGNED NOT NULL,
  PRIMARY KEY (response_id, tag_id),
  CONSTRAINT {p}fk_rt_response FOREIGN KEY (response_id) REFERENCES {p}responses(id) ON DELETE CASCADE,
  CONSTRAINT {p}fk_rt_tag FOREIGN KEY (tag_id) REFERENCES {p}tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "You said, we did" — improvements a business publishes on its public wall to close the loop.
CREATE TABLE {p}updates (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  title       VARCHAR(190) NOT NULL,
  body        TEXT         NULL,
  created_at  DATETIME     NOT NULL,
  CONSTRAINT {p}fk_updates_business FOREIGN KEY (business_id) REFERENCES {p}businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE {p}password_resets (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  token_hash CHAR(64)     NOT NULL,
  expires_at DATETIME     NOT NULL,
  used_at    DATETIME     NULL,
  CONSTRAINT {p}fk_resets_user FOREIGN KEY (user_id) REFERENCES {p}users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Generic hit counter used by App\Throttle for login and submission rate limits.
CREATE TABLE {p}throttle (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(120) NOT NULL,
  created_at DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX {p}ix_throttle_bucket ON {p}throttle (bucket, created_at);

CREATE TABLE {p}audit_log (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NULL,
  business_id INT UNSIGNED NULL,
  action      VARCHAR(80)  NOT NULL,
  detail      VARCHAR(500) NULL,
  ip          VARCHAR(45)  NULL,
  created_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX {p}ix_audit_created ON {p}audit_log (created_at);
