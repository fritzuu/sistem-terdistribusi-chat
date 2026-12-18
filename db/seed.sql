-- =====================================================================
-- Seed — user contoh untuk demo (password semua: "password123")
-- Password hash = bcrypt dari "password123", verified saat generate.
-- =====================================================================

INSERT INTO users (username, email, nama, password_hash, role) VALUES
    ('alice', 'alice@example.com', 'Alice', '$2y$12$pUFB5xQbJ3TLhtj7j3R5qOaSN9.hXk21C3mX5VyRbA9KiXJiD1H9i', 'user'),
    ('bob',   'bob@example.com',   'Bob',   '$2y$12$pUFB5xQbJ3TLhtj7j3R5qOaSN9.hXk21C3mX5VyRbA9KiXJiD1H9i', 'user'),
    ('carol', 'carol@example.com', 'Carol', '$2y$12$pUFB5xQbJ3TLhtj7j3R5qOaSN9.hXk21C3mX5VyRbA9KiXJiD1H9i', 'user'),
    ('admin', 'admin@example.com', 'Admin', '$2y$12$pUFB5xQbJ3TLhtj7j3R5qOaSN9.hXk21C3mX5VyRbA9KiXJiD1H9i', 'backup_admin')
ON CONFLICT (username) DO NOTHING;
