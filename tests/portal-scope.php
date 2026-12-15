<?php
require dirname(__DIR__) . '/protected/components/PortalScope.php';

class User
{
    static function model() { return new self; }
    function findByPk($id) {
        return (object)['id'=>$id, 'active'=>$id !== 99,
            'idGroup'=>(object)['id_user_type'=>$id === 1 ? 1 : 3]];
    }
}
$count = 0;
function checkScope($expected, callable $check)
{
    global $count;
    ++$count;
    try {
        $allowed = $check();
    } catch (DomainException $e) {
        $allowed = false;
    }
    if ($allowed !== $expected) throw new Exception("Scope check $count failed");
}
$api = (object)['api_key'=>'portal_fixture','idUser'=>User::model()->findByPk(1)];
foreach ([null, '1','99','21','21x'] as $target) {
    $post = ['module'=>'sip','action'=>'read','portal_user_id'=>$target];
    checkScope($target === '21', static function () use ($api,$post) {
        return PortalScope::resolve($api,'sip','sip/read',$post)->id === 21;
    });
}
foreach ([21,22] as $owner) {
    $owns = static function ($table,$id) use ($owner) {
        return $id === $owner * 10;
    };
    foreach (['campaign','phonebook','phonenumber','sip','campaignreport','campaigndashboard'] as $module) {
        foreach (['read','save','destroy'] as $action) {
            foreach ([210,220] as $id) {
                $post = compact('module','action','id') + ['id_phonebook'=>$owner*10];
                $valid = $id === $owner*10 && ($action === 'read' || !in_array($module,['campaignreport','campaigndashboard']));
                checkScope($valid, static function () use ($owner,$module,$action,$post,$owns) {
                    PortalScope::validate($owner,$module,"$module/$action",$post,$owns);
                    return true;
                });
            }
        }
    }
    foreach (['id_run','run_phonebook','voice_sip_id','id_sip_0','id_queue_0','id_ivr_0',
        'id_phonebook_array','rows','owner','id_user'] as $field) {
        $post = ['module'=>'campaign','action'=>'save',$field=>($owner === 21 ? '220' : '210')];
        checkScope(false, static function () use ($owner,$post,$owns) {
            PortalScope::validate($owner,'campaign','campaign/save',$post,$owns);
            return true;
        });
    }
}
echo "$count ownership checks passed\n";
