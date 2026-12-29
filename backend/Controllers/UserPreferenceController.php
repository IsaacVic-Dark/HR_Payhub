<?php

namespace App\Controllers;

use App\Services\DB;
use App\Middleware\AuthMiddleware;

/** Per-user display preferences. Always acts on the signed-in user only. */
class UserPreferenceController
{
    private const RECORD_VIEWS = ['drawer', 'page'];

    public function show()
    {
        header('Content-Type: application/json');
        try {
            $user = (array) AuthMiddleware::getCurrentUser();
            $rows = DB::raw(
                'SELECT record_view FROM user_preferences WHERE user_id = :user_id',
                ['user_id' => $user['id']]
            );
            // null = never chosen; the app then uses the drawer.
            $view = !empty($rows) ? ((array) $rows[0])['record_view'] : null;
            echo json_encode(['success' => true, 'data' => ['record_view' => $view]]);
        } catch (\Exception $e) {
            error_log('Preferences read error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Could not load preferences']);
        }
    }

    public function update()
    {
        header('Content-Type: application/json');
        $input = json_decode(file_get_contents('php://input'), true);
        $view = $input['record_view'] ?? null;

        if (!in_array($view, self::RECORD_VIEWS, true)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'record_view must be drawer or page']);
            return;
        }

        try {
            $user = (array) AuthMiddleware::getCurrentUser();
            DB::raw(
                'INSERT INTO user_preferences (user_id, record_view) VALUES (:user_id, :view)
                 ON DUPLICATE KEY UPDATE record_view = VALUES(record_view)',
                ['user_id' => $user['id'], 'view' => $view]
            );
            echo json_encode(['success' => true, 'data' => ['record_view' => $view]]);
        } catch (\Exception $e) {
            error_log('Preferences save error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => 'Could not save preferences']);
        }
    }
}
