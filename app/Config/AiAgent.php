<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class AiAgent extends BaseConfig
{
    public string $geminiApiKey   = '';
    public string $platformApiKey = '';
    public string $geminiModel    = 'gemini-3.5-flash-lite';
    public int $maxToolRounds     = 5;
    public int $timeoutSeconds    = 25;

    public function __construct()
    {
        parent::__construct();

        // Key aktif diisi oleh GeminiAgentService::forTenant() (key tenant atau platform).
        $this->geminiApiKey   = '';
        $this->platformApiKey = trim((string) env('GEMINI_API_KEY', ''));

        $model = trim((string) env('GEMINI_MODEL', 'gemini-3.5-flash-lite'));
        if ($model !== '') {
            $this->geminiModel = $model;
        }

        $maxRounds = (int) env('GEMINI_MAX_TOOL_ROUNDS', 5);
        if ($maxRounds >= 1 && $maxRounds <= 10) {
            $this->maxToolRounds = $maxRounds;
        }

        $timeout = (int) env('GEMINI_TIMEOUT', 25);
        if ($timeout >= 5 && $timeout <= 60) {
            $this->timeoutSeconds = $timeout;
        }
    }

    public function isConfigured(): bool
    {
        return $this->geminiApiKey !== '';
    }
}
