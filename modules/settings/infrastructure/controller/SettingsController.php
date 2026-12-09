<?php
declare(strict_types=1);

namespace SermonPress\IA\Settings\infrastructure\controller;

use SermonPress\IA\Settings\application\service\ConnectionSettingsService;
use SermonPress\IA\Settings\domain\exception\SettingsException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Thin REST controller for SermonAudio connection and plugin settings.
 */
final class SettingsController
{
    public function __construct(private readonly ConnectionSettingsService $service)
    {
    }

    public function getState(): \WP_REST_Response
    {
        return new \WP_REST_Response($this->service->getState(), 200);
    }

    public function saveSettings(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            $result = $this->service->saveSettings($params, true);
            return new \WP_REST_Response($result, 200);
        } catch (SettingsException $e) {
            return new \WP_Error('spia_settings_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Settings save failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while saving settings.', ['status' => 500]);
        }
    }

    public function testConnection(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $params = $request->get_json_params();
            if (!is_array($params)) {
                $params = $request->get_params();
            }
            $result = $this->service->testConnection($params);
            return new \WP_REST_Response($result, 200);
        } catch (SettingsException $e) {
            return new \WP_Error('spia_connection_error', $e->getMessage(), ['status' => $e->statusCode()]);
        } catch (\Throwable $e) {
            error_log('[SermonPress AI] Connection test failed: ' . $e->getMessage());
            return new \WP_Error('spia_internal_error', 'Unexpected error while testing connection.', ['status' => 500]);
        }
    }
}
