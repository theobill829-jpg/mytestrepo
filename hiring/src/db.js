const mysql = require('mysql2/promise');

function createPool(db) {
  return mysql.createPool({ ...db, charset: 'utf8mb4', timezone: 'Z', connectionLimit: 5 });
}

const TABLES = [
  `CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(100) NOT NULL
  )`,
  `CREATE TABLE IF NOT EXISTS sessions (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INT NOT NULL,
    csrf CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
  )`,
  `CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    status ENUM('draft','open','closed') NOT NULL DEFAULT 'draft',
    type ENUM('job','freelance','internship') NOT NULL,
    location VARCHAR(120) NOT NULL DEFAULT '',
    remote BOOLEAN NOT NULL DEFAULT FALSE,
    pay_en VARCHAR(160) NOT NULL,
    pay_nl VARCHAR(160) NOT NULL DEFAULT '',
    title_en VARCHAR(160) NOT NULL,
    title_nl VARCHAR(160) NOT NULL DEFAULT '',
    work_en TEXT NOT NULL,
    work_nl TEXT NOT NULL,
    wants_en TEXT NOT NULL,
    wants_nl TEXT NOT NULL,
    question1_en VARCHAR(300) NOT NULL DEFAULT '',
    question1_nl VARCHAR(300) NOT NULL DEFAULT '',
    question2_en VARCHAR(300) NOT NULL DEFAULT '',
    question2_nl VARCHAR(300) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL
  )`,
  `CREATE TABLE IF NOT EXISTS applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    submission_key CHAR(36) NOT NULL UNIQUE,
    stage ENUM('new','reviewing','interview','offer','hired','rejected') NOT NULL DEFAULT 'new',
    lang CHAR(2) NOT NULL,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(40) NOT NULL DEFAULT '',
    portfolio VARCHAR(500) NOT NULL DEFAULT '',
    question1 VARCHAR(300) NOT NULL DEFAULT '',
    answer1 TEXT NOT NULL,
    question2 VARCHAR(300) NOT NULL DEFAULT '',
    answer2 TEXT NOT NULL,
    keep_year BOOLEAN NOT NULL DEFAULT FALSE,
    consent_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (role_id) REFERENCES roles(id)
  )`,
  `CREATE TABLE IF NOT EXISTS cvs (
    application_id INT PRIMARY KEY,
    filename VARCHAR(200) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    data MEDIUMBLOB NOT NULL,
    FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
  )`,
  `CREATE TABLE IF NOT EXISTS notes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    author VARCHAR(190) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
  )`,
  `CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    author VARCHAR(190) NOT NULL,
    subject VARCHAR(250) NOT NULL,
    body TEXT NOT NULL,
    created_at DATETIME NOT NULL,
    FOREIGN KEY (application_id) REFERENCES applications(id) ON DELETE CASCADE
  )`,
];

async function migrate(pool) {
  for (const sql of TABLES) {
    await pool.query(`${sql} ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`);
  }
}

module.exports = { createPool, migrate };
