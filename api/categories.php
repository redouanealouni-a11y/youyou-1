<?php

require_once __DIR__ . '/../config/database.php';

if (php_sapi_name() !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $db = Database::getInstance();
    $method = $_SERVER['REQUEST_METHOD'];
    $path = $_SERVER['PATH_INFO'] ?? '';

    // Parse input data
    $input = get_request_input();

    // GET /api/categories - Récupérer toutes les catégories actives
    if ($method === 'GET' && empty($path)) {
        $categories = $db->fetchAll(
            "SELECT 
                id, 
                code, 
                nom as name, 
                description, 
                icone, 
                couleur, 
                ordre_affichage
            FROM categories_pieces_achat 
            WHERE actif = true 
            ORDER BY ordre_affichage ASC, nom ASC"
        );

        jsonResponse([
            'success' => true,
            'data' => $categories,
            'count' => count($categories)
        ]);
    }

    // GET /api/categories?id={id} - Récupérer une catégorie par ID
    elseif ($method === 'GET' && !empty($_GET['id'])) {
        $id = $_GET['id'];
        $category = $db->fetchOne(
            "SELECT 
                id, 
                code, 
                nom as name, 
                description, 
                icone, 
                couleur, 
                actif as is_active, 
                ordre_affichage,
                created_at,
                updated_at
            FROM categories_pieces_achat 
            WHERE id = ? AND actif = true",
            [$id]
        );

        if (!$category) {
            handleError('Catégorie non trouvée', 404);
        }

        jsonResponse(['success' => true, 'data' => $category]);
    }

    // POST /api/categories - Créer une nouvelle catégorie
    elseif ($method === 'POST' && empty($path)) {
        if (empty($input) || !isset($input['code']) || !isset($input['nom'])) {
            handleError('Code et nom de catégorie requis', 400);
        }

        $code = trim(strtoupper($input['code']));
        $nom = trim($input['nom']);
        
        if (empty($code) || empty($nom)) {
            handleError('Le code et le nom de la catégorie ne peuvent pas être vides', 400);
        }

        // Vérifier si la catégorie existe déjà
        $existing = $db->fetchOne(
            "SELECT id FROM categories_pieces_achat WHERE code = ? AND actif = true",
            [$code]
        );

        if ($existing) {
            handleError('Une catégorie avec ce code existe déjà', 409);
        }

        try {
            $newCategory = $db->fetchOne(
                "INSERT INTO categories_pieces_achat (code, nom, description, icone, couleur, ordre_affichage) 
                VALUES (?, ?, ?, ?, ?, ?) RETURNING id, code, nom, description, icone, couleur, ordre_affichage",
                [
                    $code, 
                    $nom, 
                    $input['description'] ?? '', 
                    $input['icone'] ?? '📋', 
                    $input['couleur'] ?? '#3B82F6', 
                    $input['ordre_affichage'] ?? 999
                ]
            );

            jsonResponse([
                'success' => true,
                'message' => 'Catégorie créée avec succès',
                'data' => $newCategory
            ], 201);

        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'duplicate key') !== false) {
                handleError('Une catégorie avec ce code existe déjà', 409);
            }
            throw $e;
        }
    }

    // PUT /api/categories?id={id} - Mettre à jour une catégorie
    elseif ($method === 'PUT' && !empty($_GET['id'])) {
        $id = $_GET['id'];

        if (empty($input)) {
            handleError('Données manquantes', 400);
        }

        // Vérifier que la catégorie existe
        $category = $db->fetchOne(
            "SELECT * FROM categories WHERE id = ? AND is_active = TRUE",
            [$id]
        );

        if (!$category) {
            handleError('Catégorie non trouvée', 404);
        }

        $updates = [];
        $params = [];

        if (isset($input['name']) && !empty(trim($input['name']))) {
            // Vérifier l'unicité du nom
            $existing = $db->fetchOne(
                "SELECT id FROM categories WHERE name = ? AND id != ? AND is_active = TRUE",
                [$input['name'], $id]
            );

            if ($existing) {
                handleError('Une catégorie avec ce nom existe déjà', 409);
            }

            $updates[] = "name = ?";
            $params[] = $input['name'];
        }

        if (isset($input['description'])) {
            $updates[] = "description = ?";
            $params[] = $input['description'];
        }

        if (empty($updates)) {
            handleError('Aucune donnée à mettre à jour', 400);
        }

        $updates[] = "updated_at = CURRENT_TIMESTAMP";
        $params[] = $id;

        try {
            $updatedCategory = $db->fetchOne(
                "UPDATE categories SET " . implode(', ', $updates) . " WHERE id = ? RETURNING *",
                $params
            );

            jsonResponse([
                'success' => true,
                'message' => 'Catégorie mise à jour avec succès',
                'data' => $updatedCategory
            ]);

        } catch (Exception $e) {
            if (strpos($e->getMessage(), 'duplicate key') !== false) {
                handleError('Une catégorie avec ce nom existe déjà', 409);
            }
            throw $e;
        }
    }

    // DELETE /api/categories?id={id} - Supprimer une catégorie
    elseif ($method === 'DELETE' && !empty($_GET['id'])) {
        $id = $_GET['id'];

        // Vérifier que la catégorie existe
        $category = $db->fetchOne(
            "SELECT * FROM categories WHERE id = ? AND is_active = TRUE",
            [$id]
        );

        if (!$category) {
            handleError('Catégorie non trouvée', 404);
        }

        // Vérifier qu'il n'y a pas de transactions liées
        $transactions = $db->fetchOne(
            "SELECT COUNT(*) as count FROM transactions WHERE category_id = ?",
            [$id]
        );

        if ($transactions['count'] > 0) {
            handleError('Impossible de supprimer une catégorie utilisée dans des transactions', 400);
        }

        // Soft delete
        $db->execute(
            "UPDATE categories SET is_active = FALSE, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
            [$id]
        );

        jsonResponse([
            'success' => true,
            'message' => 'Catégorie supprimée avec succès'
        ]);
    } else {
        handleError('Endpoint non trouvé', 404);
    }

} catch (Exception $e) {
    handleError($e->getMessage(), 500);
}
