<?php
class ControllerExtensionExtensionPromotion extends Controller {
	public function index() {
		if (!$this->user->hasPermission('access','extension/feed/google_base')) { return ''; }
        $this->load->language('marketing/merchant_api','merchant_api');
        return $this->load->view('extension/extension/promotion',[
            'name'=>$this->language->get('merchant_api')->get('heading_title'),
            'href'=>$this->url->link('marketing/merchant_api','user_token='.$this->session->data['user_token'],true)
        ]);
	}
}
