<?php
class ControllerCronSecurity extends Controller {
    public function index($args = array()) {
        $result=(new \CodeCart\Core\StorageMaintenance($this->registry))->run();
        // GDPR has its own legal retention and linked audit cleanup; do not fold it
        // into general technical data retention.
        $errors=(int)$result['errors'];
        $extra=0;
        try {
            $days=(int)$this->config->get('codecart_gdpr_retention_days');
            $extra+=(new \CodeCart\Core\GdprManager($this->registry))->cleanup($days>0?$days:365);
            $q=$this->db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".$this->db->escape(DB_PREFIX.'codecart_gdpr_request')."' LIMIT 1");
            if ($q->num_rows) {
                $this->db->query("DELETE FROM ".DB_PREFIX."codecart_gdpr_request WHERE date_expire < NOW() AND status='pending' LIMIT 500");
                $extra+=(int)$this->db->countAffected();
            }
        } catch (\Throwable $e) { $errors++; $this->log->write('GDPR retention cleanup: '.$e->getMessage()); }
        $result['counts']['gdpr']=$extra;
        $result['deleted']+=$extra;
        $result['errors']=$errors;
        $result['success']=$errors===0;
        $result['message']='Maintenance: removed '.$result['deleted'].', errors '.$errors;
        return $result;
    }
}
