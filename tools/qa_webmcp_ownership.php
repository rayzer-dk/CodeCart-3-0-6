<?php
$root=dirname(__DIR__);
class Controller {
    protected $config;
    public function __construct($registry) { $this->config=$registry; }
    public function __get($key) { throw new RuntimeException('Unexpected service: '.$key); }
}
class WebMcpConfig {
    public function get($key) {
        return ['codecart_webmcp_status'=>1,'config_store_id'=>0,'module_codecart_ai_ready_pro_status'=>1,'module_codecart_ai_ready_pro_webmcp_frontend_status'=>1][$key] ?? null;
    }
}
require $root.'/upload/catalog/controller/startup/codecart_ai_ready.php';
(new ControllerStartupCodeCartAiReady(new WebMcpConfig()))->index();
$js=file_get_contents($root.'/upload/catalog/view/javascript/codecart/webmcp.js');
if (!str_contains($js,'window.toolManager') || !str_contains($js,'document.modelContext') || !str_contains($js,'naturalLanguageProperties') || !str_contains($js,'outputSchema') || !str_contains($js,'__CodeCartCoreWebMCPRegistration') || str_contains($js,'navigator.modelContext')) { throw new RuntimeException('Registration contract changed'); }
echo "PASS: core defers to active AI Ready PRO, no extra service access\n";
