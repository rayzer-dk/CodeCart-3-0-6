<?php
declare(strict_types=1);
define('DB_PREFIX','qa_');
require dirname(__DIR__) . '/upload/system/library/codecart/src/AdminRolePolicy.php';

function checkRole(bool $condition, string $why): void {
    if (!$condition) { throw new RuntimeException($why); }
}
$rootPermissions = array('access'=>array('user/user','user/user_permission','sale/order','catalog/product'), 'modify'=>array('user/user','user/user_permission','sale/order','catalog/product'));
$delegated = array('access'=>array('user/user','user/user_permission','sale/order'), 'modify'=>array('user/user','user/user_permission','sale/order'));
$ordinary = array('access'=>array('sale/order'), 'modify'=>array('sale/order'));
$db = new class($rootPermissions,$delegated,$ordinary) {
    public $users = array(1=>array('user_id'=>1,'user_group_id'=>7,'status'=>1),2=>array('user_id'=>2,'user_group_id'=>2,'status'=>1),3=>array('user_id'=>3,'user_group_id'=>3,'status'=>1),4=>array('user_id'=>4,'user_group_id'=>7,'status'=>1));
    public $groups;
    public function __construct($root,$delegate,$ordinary) { $this->groups = array(7=>$root,2=>$delegate,3=>$ordinary,5=>array('access'=>array('catalog/product'),'modify'=>array('catalog/product'))); }
    public function query($sql) {
        if (preg_match("/WHERE u.user_id = '(\d+)'/", $sql, $m)) {
            $u=$this->users[(int)$m[1]] ?? null;
            $row=$u && $u['status'] ? array('user_group_id'=>$u['user_group_id'],'permission'=>json_encode($this->groups[$u['user_group_id']])) : array();
        } elseif (strpos($sql,"SELECT user_group_id FROM")===0) { $row=array('user_group_id'=>7); }
        elseif (preg_match("/WHERE user_group_id = '(\d+)'/", $sql, $m)) {
            $id=(int)$m[1];
            if (strpos($sql,'COUNT(*)')!==false) {
                $activeOnly=strpos($sql,"AND status = '1'")!==false;
                $row=array('total'=>count(array_filter($this->users,static fn($u)=>$u['user_group_id']===$id && (!$activeOnly || $u['status']))));
            } else { $row=isset($this->groups[$id]) ? array('permission'=>json_encode($this->groups[$id])) : array(); }
        } elseif (preg_match("/WHERE user_id = '(\d+)'/", $sql, $m)) { $row=$this->users[(int)$m[1]] ?? array(); }
        else { throw new RuntimeException('Unexpected policy query: '.$sql); }
        return (object)array('row'=>$row,'num_rows'=>$row?1:0);
    }
};
$actor=new class { public $id=2; public $group=2; public function isLogged(){return $this->id;} public function getId(){return $this->id;} public function getGroupId(){return $this->group;} };
$registry=new class($db,$actor) { private $values; public function __construct($db,$actor){$this->values=array('db'=>$db,'user'=>$actor);} public function get($key){return $this->values[$key];} };
$policy=new \CodeCart\Core\AdminRolePolicy($registry);
checkRole(!$policy->canSaveUser(1,array('user_group_id'=>7,'status'=>1)), 'delegate cannot edit root credentials');
checkRole(!$policy->canSaveUser(0,array('user_group_id'=>7,'status'=>1)), 'delegate cannot assign root');
checkRole(!$policy->canSaveUser(3,array('user_group_id'=>5,'status'=>1)), 'delegate cannot grant unavailable routes');
checkRole($policy->canSaveUser(3,array('user_group_id'=>3,'status'=>1)), 'delegate can manage subordinate');
checkRole(!$policy->canSaveGroup(7,$rootPermissions), 'delegate cannot edit root group');
checkRole(!$policy->canSaveGroup(0,$delegated), 'delegate cannot create privileged group');
checkRole($policy->canSaveGroup(0,$ordinary), 'delegate can define subordinate group');
checkRole(!$policy->canDeleteUser(1), 'delegate cannot delete root');
$actor->id=1; $actor->group=7; $policy=new \CodeCart\Core\AdminRolePolicy($registry);
checkRole($policy->canSaveUser(0,array('user_group_id'=>7,'status'=>1)), 'root may add a root administrator');
checkRole(!$policy->canSaveUser(1,array('user_group_id'=>7,'status'=>0)), 'root cannot self-disable');
checkRole(!$policy->canSaveGroup(7,$ordinary), 'root role cannot lose role management access');
checkRole($policy->canDeleteUser(4), 'root may remove another root while self remains active');
checkRole(!$policy->canDeleteGroup(7), 'root group is protected');
$actor->id=4; $actor->group=7; $policy=new \CodeCart\Core\AdminRolePolicy($registry);
checkRole(!$policy->canDeleteUser(1), 'original root anchor is protected');
echo "PASS admin role boundary, custom root group and subordinate delegation\n";
