PRAGMA foreign_keys = ON;

INSERT INTO users (id, name, email, password, role) VALUES
(1, 'PaperFlow Admin', 'admin@paperflow.test',
 '$2y$10$t/z0G0GhLose5FM.vnQUwetlWKBKo4RsII5EnD4M9tsnzL6ibbMWS',
 'administrateur');

INSERT INTO customers (id, last_name, first_name, phone, email, address) VALUES
(1, 'Rakoto', 'Miora', '0341111111', 'miora@example.test', 'Antananarivo');

INSERT INTO categories (id, name, description) VALUES
(1, 'Écriture', 'Stylos et crayons'),
(2, 'Papier', 'Cahiers et feuilles'),
(3, 'Classement', 'Classeurs et chemises');

INSERT INTO products
  (id, category_id, name, description, reference, price, stock_quantity)
VALUES
(1, 1, 'Stylo bleu', 'Stylo à bille bleu', 'ECR-001', 1000.00, 98),
(2, 2, 'Cahier 200 pages', 'Cahier grand format', 'PAP-001', 4000.00, 39),
(3, 3, 'Classeur A4', 'Classeur à anneaux', 'CLA-001', 7000.00, 20);

INSERT INTO orders (id, customer_id, user_id, order_date, total_amount, status) VALUES
(1, 1, 1, '2026-01-15 10:00:00', 6000.00, 'validée');

INSERT INTO order_lines (id, order_id, product_id, quantity, unit_price, subtotal) VALUES
(1, 1, 1, 2, 1000.00, 2000.00),
(2, 1, 2, 1, 4000.00, 4000.00);

-- Compte de démonstration local : admin@paperflow.test / PaperFlow123!