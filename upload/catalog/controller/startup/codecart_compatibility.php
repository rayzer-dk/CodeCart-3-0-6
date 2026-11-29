<?php
class ControllerStartupCodecartCompatibility extends Controller {
    public function index() {
        \CodeCart\Core\Unishop2Compatibility::initializeSettings($this->registry);
    }
}
