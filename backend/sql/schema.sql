-- UniHub University — database schema (MySQL 8 / MariaDB 10.4+)
-- 14 related tables. Run: mysql -u root -p < backend/sql/schema.sql

DROP DATABASE IF EXISTS unihub;
CREATE DATABASE unihub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE unihub;

-- 1. roles ---------------------------------------------------------------
CREATE TABLE roles (
  id   TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name VARCHAR(20) NOT NULL UNIQUE
) ENGINE=InnoDB;

-- 2. users ---------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  role_id       TINYINT UNSIGNED NOT NULL,
  first_name    VARCHAR(60)  NOT NULL,
  last_name     VARCHAR(60)  NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  phone         VARCHAR(25)  NULL,
  dob           DATE         NULL,
  avatar        VARCHAR(255) NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

-- 3. faculties -----------------------------------------------------------
CREATE TABLE faculties (
  id          TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name        VARCHAR(80)  NOT NULL UNIQUE,
  slug        VARCHAR(20)  NOT NULL UNIQUE,           -- used for the course image
  description VARCHAR(255) NOT NULL,
  icon        VARCHAR(10)  NOT NULL DEFAULT ''
) ENGINE=InnoDB;

-- 4. teachers ------------------------------------------------------------
CREATE TABLE teachers (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  faculty_id TINYINT UNSIGNED NOT NULL,
  full_name  VARCHAR(120) NOT NULL,
  email      VARCHAR(190) NOT NULL UNIQUE,
  bio        VARCHAR(500) NOT NULL DEFAULT '',
  CONSTRAINT fk_teachers_faculty FOREIGN KEY (faculty_id) REFERENCES faculties(id)
) ENGINE=InnoDB;

-- 5. semesters -----------------------------------------------------------
CREATE TABLE semesters (
  id         TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name       VARCHAR(30) NOT NULL UNIQUE,
  start_date DATE NOT NULL,
  end_date   DATE NOT NULL,
  CONSTRAINT chk_semester_dates CHECK (end_date > start_date)
) ENGINE=InnoDB;

-- 6. rooms ---------------------------------------------------------------
CREATE TABLE rooms (
  id       SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  name     VARCHAR(30) NOT NULL UNIQUE,
  building VARCHAR(40) NOT NULL,
  capacity SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- 7. courses -------------------------------------------------------------
CREATE TABLE courses (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  code        VARCHAR(12)  NOT NULL UNIQUE,
  title       VARCHAR(150) NOT NULL,
  faculty_id  TINYINT UNSIGNED NOT NULL,
  teacher_id  INT UNSIGNED NOT NULL,
  semester_id TINYINT UNSIGNED NOT NULL,
  level       ENUM('Beginner','Intermediate','Advanced') NOT NULL,
  credits     TINYINT UNSIGNED NOT NULL,
  capacity    SMALLINT UNSIGNED NOT NULL,
  description TEXT NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_course_credits  CHECK (credits BETWEEN 1 AND 10),
  CONSTRAINT chk_course_capacity CHECK (capacity BETWEEN 1 AND 500),
  CONSTRAINT fk_courses_faculty  FOREIGN KEY (faculty_id)  REFERENCES faculties(id),
  CONSTRAINT fk_courses_teacher  FOREIGN KEY (teacher_id)  REFERENCES teachers(id),
  CONSTRAINT fk_courses_semester FOREIGN KEY (semester_id) REFERENCES semesters(id),
  INDEX idx_courses_faculty (faculty_id),
  INDEX idx_courses_teacher (teacher_id)
) ENGINE=InnoDB;

-- 8. course_features -----------------------------------------------------
CREATE TABLE course_features (
  id        INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  course_id INT UNSIGNED NOT NULL,
  text      VARCHAR(200) NOT NULL,
  CONSTRAINT fk_features_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 9. course_schedule (one row per weekday of a course) -------------------
CREATE TABLE course_schedule (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  course_id  INT UNSIGNED NOT NULL,
  room_id    SMALLINT UNSIGNED NOT NULL,
  weekday    TINYINT UNSIGNED NOT NULL,               -- 1 = Monday ... 6 = Saturday
  start_time TIME NOT NULL,
  end_time   TIME NOT NULL,
  CONSTRAINT chk_schedule_weekday CHECK (weekday BETWEEN 1 AND 6),
  CONSTRAINT chk_schedule_time    CHECK (end_time > start_time),
  CONSTRAINT fk_schedule_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_schedule_room   FOREIGN KEY (room_id)   REFERENCES rooms(id),
  UNIQUE KEY uq_course_weekday (course_id, weekday)
) ENGINE=InnoDB;

-- 10. enrollments --------------------------------------------------------
CREATE TABLE enrollments (
  id          INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id     INT UNSIGNED NOT NULL,
  course_id   INT UNSIGNED NOT NULL,
  group_label CHAR(1) NOT NULL,
  format      ENUM('On campus','Online','Hybrid') NOT NULL,
  phone       VARCHAR(25) NOT NULL,
  comment     VARCHAR(300) NOT NULL DEFAULT '',
  status      ENUM('pending','confirmed','rejected','cancelled') NOT NULL DEFAULT 'pending',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_enroll_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_enroll_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
  INDEX idx_enroll_course_status (course_id, status),
  INDEX idx_enroll_user_status   (user_id, status),
  INDEX idx_enroll_created       (created_at)
) ENGINE=InnoDB;

-- 11. reviews ------------------------------------------------------------
CREATE TABLE reviews (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  course_id  INT UNSIGNED NOT NULL,
  rating     TINYINT UNSIGNED NOT NULL,
  comment    VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_reviews_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_reviews_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  UNIQUE KEY uq_review_user_course (user_id, course_id)
) ENGINE=InnoDB;

-- 12. news ---------------------------------------------------------------
CREATE TABLE news (
  id           INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  author_id    INT UNSIGNED NULL,
  tag          ENUM('Admissions','Research','Campus','Events') NOT NULL,
  title        VARCHAR(160) NOT NULL,
  summary      VARCHAR(255) NOT NULL,
  body         TEXT NOT NULL,
  published_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 13. messages (contact form) --------------------------------------------
CREATE TABLE messages (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  name       VARCHAR(120) NOT NULL,
  email      VARCHAR(190) NOT NULL,
  subject    VARCHAR(60)  NOT NULL,
  message    TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_messages_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 14. audit_log (written inside transactions) ----------------------------
CREATE TABLE audit_log (
  id         INT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(40) NOT NULL,
  entity     VARCHAR(30) NOT NULL,
  entity_id  INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
