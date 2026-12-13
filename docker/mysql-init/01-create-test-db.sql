-- Database terpisah untuk PHPUnit (grup koneksi `tests` di app/Config/Database.php).
-- Hanya dijalankan MySQL saat volume database pertama kali dibuat.
CREATE DATABASE IF NOT EXISTS stoq_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON stoq_test.* TO 'stoq'@'%';
FLUSH PRIVILEGES;
