PRAGMA foreign_keys = ON;

-- 1. Les rôles d'abord (users en dépend).
INSERT INTO roles (id, name, label, description) VALUES
(1, 'utilisateur',    'Employé',        'Saisit les commandes'),
(2, 'gestionnaire',   'Gestionnaire',   'Gère les produits et les commandes'),
(3, 'administrateur', 'Administrateur', 'Gère les comptes et les droits');

-- 2. Les utilisateurs, avec role_id.
INSERT INTO users (id, name, email, password, role_id) VALUES
(1, 'PaperFlow Admin', 'admin@paperflow.test',
 '$2y$10$t/z0G0GhLose5FM.vnQUwetlWKBKo4RsII5EnD4M9tsnzL6ibbMWS',
 3),
(2, 'Rakoto Miora', 'miora.rakoto@paperflow.test',
 '$2y$10$t/z0G0GhLose5FM.vnQUwetlWKBKo4RsII5EnD4M9tsnzL6ibbMWS',
 2),
(3, 'Andrianina Tiana', 'tiana.andrianina@paperflow.test',
 '$2y$10$t/z0G0GhLose5FM.vnQUwetlWKBKo4RsII5EnD4M9tsnzL6ibbMWS',
 1);

-- 3. Les 5 clients.
INSERT INTO customers (id, last_name, first_name, phone, email, address) VALUES
(1, 'Rakoto',    'Miora',   '0341111111', 'miora.rakoto@example.test',   'Antananarivo'),
(2, 'Rabe',      'Jean',    '0342222222', 'jean.rabe@example.test',      'Antananarivo'),
(3, 'Rasoa',     'Hanta',   '0343333333', 'hanta.rasoa@example.test',    'Toamasina'),
(4, 'Randria',   'Lova',    '0344444444', 'lova.randria@example.test',   'Fianarantsoa'),
(5, 'Razafy',    'Sitraka', '0345555555', 'sitraka.razafy@example.test', 'Mahajanga');

-- 4. Les catégories.
INSERT INTO categories (id, name, description) VALUES
(1, 'Écriture',   'Stylos et crayons'),
(2, 'Papier',     'Cahiers et feuilles'),
(3, 'Classement', 'Classeurs et chemises');

-- 5. Les produits.
INSERT INTO products
  (id, category_id, name, description, reference, price, stock_quantity)
VALUES
(1, 1, 'Stylo bleu', 'Stylo à bille bleu', 'ECR-001', 1000.00, 98),
(2, 2, 'Cahier 200 pages', 'Cahier grand format', 'PAP-001', 4000.00, 39),
(3, 3, 'Classeur A4', 'Classeur à anneaux', 'CLA-001', 7000.00, 20);

-- 6. Les statuts des commandes.
INSERT INTO order_statuses (id, name, label) VALUES
(1, 'draft', 'Brouillon'),
(2, 'pending', 'En attente'),
(3, 'validated', 'Validée'),
(4, 'delivered', 'Livrée'),
(5, 'cancelled', 'Annulée');

-- 7. Une commande par client.
INSERT INTO orders (id, customer_id, user_id, order_date, total_amount, status_id) VALUES
(1, 1, 1, '2026-01-15 10:00:00',  6000.00, 3),
(2, 2, 2, '2026-01-20 14:30:00',  4000.00, 3),
(3, 3, 3, '2026-02-03 09:15:00',  8000.00, 2),
(4, 4, 1, '2026-02-10 16:45:00', 15000.00, 3),
(5, 5, 2, '2026-02-18 11:00:00',  3000.00, 1);

-- 7. Les lignes de commande.
INSERT INTO order_lines (id, order_id, product_id, quantity, unit_price, subtotal) VALUES
-- Commande 1 : client Rakoto Miora (2 stylos + 1 cahier)
(1, 1, 1, 2, 1000.00, 2000.00),
(2, 1, 2, 1, 4000.00, 4000.00),
-- Commande 2 : client Rabe Jean (1 cahier)
(3, 2, 2, 1, 4000.00, 4000.00),
-- Commande 3 : client Rasoa Hanta (2 classeurs)
(4, 3, 3, 2, 7000.00, 14000.00),
-- Commande 4 : client Randria Lova (1 classeur + 2 stylos + 2 cahiers)
(5, 4, 3, 1, 7000.00,  7000.00),
(6, 4, 1, 2, 1000.00,  2000.00),
(7, 4, 2, 2, 4000.00,  8000.00),
-- Commande 5 : client Razafy Sitraka (3 stylos)
(8, 5, 1, 3, 1000.00,  3000.00);

-- Comptes de démonstration locaux (mot de passe : PaperFlow123!)
-- admin@paperflow.test       → administrateur
-- miora.rakoto@paperflow.test → gestionnaire
-- tiana.andrianina@paperflow.test → utilisateur