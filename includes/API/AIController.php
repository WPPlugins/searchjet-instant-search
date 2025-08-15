<?php

namespace SearchJet\API;

use WP_REST_Request;
use WP_REST_Response;

class AIController {

    public static function init() {
        add_action('rest_api_init', function () {
            register_rest_route('searchjet/v1', '/ai-agents', [
                [
                    'methods' => 'GET',
                    'callback' => [self::class, 'get_agents'],
                    'permission_callback' => function () {
                        return true;
                    },
                ],
                [
                    'methods' => 'POST',
                    'callback' => [self::class, 'save_agents'],
                    'permission_callback' => function () {
                        return current_user_can('manage_options');
                    },
                ],
            ]);
        });
    }

    public static function get_agents() {
        $agents = get_option('searchjet_ai_agents', []);
        return rest_ensure_response($agents);
    }

    public static function save_agents(WP_REST_Request $request) {
        if (!current_user_can('manage_options')) {
            return wp_send_json_error(['message' => 'Unauthorized'], 403);
        }

        $agents = $request->get_param('agents');
        if (!is_array($agents)) {
            return wp_send_json_error(['message' => 'Invalid agents data'], 400);
        }

        update_option('searchjet_ai_agents', $agents);

        return rest_ensure_response(['success' => true]);
    }
}
