<?php

// Only dedicated, root-owned portal keys may delegate to a client.
final class PortalScope
{
    private const TABLES = [
        'campaign'=>'campaign', 'campaignreport'=>'campaign', 'campaigndashboard'=>'campaign',
        'phonebook'=>'phonebook', 'phonenumber'=>'phonenumber', 'sip'=>'sip',
    ];

    public static function resolve($api, $controller, $path, array $post)
    {
        $service = $api->idUser;
        if (strncmp($api->api_key, 'portal_', 7) !== 0) {
            if (array_key_exists('portal_user_id', $post)) {
                throw new DomainException();
            }
            return null;
        }
        $owner = self::id($post['portal_user_id'] ?? null);
        if ((int)$service->id !== 1 || (int)$service->idGroup->id_user_type !== 1
            || (int)$service->active !== 1 || $_FILES || $_GET) {
            throw new DomainException();
        }
        $client = User::model()->findByPk($owner);
        if (!$client || (int)$client->active !== 1 || (int)$client->idGroup->id_user_type !== 3) {
            throw new DomainException();
        }
        self::validate($owner, strtolower($controller), $path, $post, static function ($table, $id) use ($owner) {
            $sql = $table === 'phonenumber'
                ? 'SELECT 1 FROM pkg_phonenumber n JOIN pkg_phonebook b ON b.id=n.id_phonebook WHERE n.id=:id AND b.id_user=:owner'
                : "SELECT 1 FROM pkg_$table WHERE id=:id AND id_user=:owner";
            return Yii::app()->db->createCommand($sql)->queryScalar([':id'=>$id, ':owner'=>$owner]);
        });
        return $client;
    }

    private static function id($value)
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string)$value)
            || (string)(int)$value !== (string)$value) {
            throw new DomainException();
        }
        return (int)$value;
    }

    public static function validate($owner, $module, $path, array $post, callable $owns)
    {
        foreach ($post as $value) {
            if (!is_scalar($value)) {
                throw new DomainException();
            }
        }
        $action = strtolower($post['action'] ?? '');
        $table = self::TABLES[$module] ?? null;
        if (!$table || strtolower($post['module'] ?? '') !== $module
            || strtolower(trim($path, '/')) !== "$module/$action"
            || array_intersect(array_keys($post), ['rows','getMenu','getFields','getModules','createUser','owner'])
            || (isset($post['id_user']) && self::id($post['id_user']) !== $owner)) {
            throw new DomainException();
        }
        $allowed = ['read'];
        if ($module === $table) {
            $allowed = ['read','save','destroy'];
        }
        if ($module === 'campaign') {
            $allowed = array_merge($allowed, ['runhistory','rundetails','runstatus','concurrencylimit',
                'voiceoptions','previewspeech','quick','quickpreview','testcampaign',
                'startcampaign','pausecampaign','resumecampaign','stopcampaign']);
        }
        if (!in_array($action, $allowed, true) || ($action !== 'read' && !empty($post['filter']))
            || ($action === 'destroy' && empty($post['id']))
            || ($module === 'phonenumber' && $action === 'save' && empty($post['id_phonebook']))) {
            throw new DomainException();
        }
        $refs = ['id'=>$table, 'campaign'=>'campaign', 'id_campaign'=>'campaign', 'id_run'=>'campaign_run',
            'voice_sip_id'=>'sip', 'id_sip_0'=>'sip', 'id_pjsip_0'=>'sip', 'id_queue_0'=>'queue',
            'id_ivr_0'=>'ivr', 'run_phonebook'=>'phonebook', 'id_phonebook'=>'phonebook'];
        foreach ($refs as $field=>$resource) {
            if (!empty($post[$field]) && !$owns($resource, self::id($post[$field]))) {
                throw new DomainException();
            }
        }
        if (!empty($post['id_phonebook_array'])) {
            foreach (explode(',', $post['id_phonebook_array']) as $book) {
                if (!$owns('phonebook', self::id($book))) {
                    throw new DomainException();
                }
            }
        }
        if ($module === 'campaign' && $action === 'save') {
            if (!empty($post['forward_number']) || !empty($post['audio']) || !empty($post['audio_2'])
                || !in_array($post['type_0'] ?? '', ['', 'undefined','pjsip','sip','queue','ivr','hangup'], true)) {
                throw new DomainException();
            }
        }
    }
}
