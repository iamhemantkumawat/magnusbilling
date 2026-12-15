<?php
class CampaignLive
{
    public static function bridges($data)
    {
        $members = $agents = $result = [];
        foreach (explode("\n", $data) as $line) {
            $fields = explode('!', trim($line));
            if (count($fields) < 13 || $fields[4] !== 'Up') continue;
            $uid = array_pop($fields);
            $bridge = array_pop($fields);
            if (!preg_match('/^[a-f0-9-]{32,36}$/iD', $bridge) || !$uid) continue;
            if (preg_match('~^PJSIP/mbcast-~', $fields[0])) {
                $members[$bridge][] = $uid;
            } elseif (preg_match('~^PJSIP/(.+)-[a-f0-9]{8}$~iD', $fields[0], $m)) {
                $agents[$bridge][] = $m[1];
            }
        }
        foreach ($members as $bridge => $ids) {
            if (count($ids) === 1 && count($agents[$bridge] ?? []) === 1) {
                $result[$ids[0]] = $agents[$bridge][0];
            }
        }
        return $result;
    }

    private static function snapshot()
    {
        // One local AMI read per three seconds across all dashboard viewers.
        $scope = PHP_SAPI === 'cli' ? 'cli' : 'web';
        $file = @fopen(Yii::app()->runtimePath.'/campaign-bridges-'.$scope.'.json', 'c+');
        if (!$file) return [];
        try {
            if (!flock($file, LOCK_EX | LOCK_NB)) return [];
            $cache = json_decode(stream_get_contents($file), true);
            if (($cache['at'] ?? 0) > time() - 3) return $cache['calls'];
            $data = AsteriskAccess::instance()->coreShowChannelsConcise();
            $calls = self::bridges($data['data'] ?? '');
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, json_encode(['at'=>time(),'calls'=>$calls]));
            return $calls;
        } catch (Throwable $e) {
            return [];
        } finally {
            fclose($file);
        }
    }

    public static function enrich(&$rows)
    {
        $calls = null;
        $names = [];
        foreach ($rows as $row) {
            if ($row['state'] !== 'active' || !$row['live_uid'] || !$row['route_type']) continue;
            if ($calls === null) $calls = self::snapshot();
            if (isset($calls[$row['live_uid']])) $names[] = $calls[$row['live_uid']];
        }
        $allowed = [];
        if ($names) {
            $browserIds = [];
            foreach ($names as $name) {
                if (preg_match('/^mbweb-([0-9]+)$/D',$name,$m)) $browserIds[] = (int)$m[1];
            }
            if ($browserIds) {
                $browsers = Yii::app()->db->createCommand()->select('id,id_user,name')->from('pkg_sip')
                    ->where(['in','id',array_unique($browserIds)])->andWhere("webrtc='hybrid'")->queryAll();
                foreach ($browsers as $sip) $allowed[$sip['id_user']]['mbweb-'.$sip['id']] = $sip['name'].' (WebRTC)';
            }
            $list = Yii::app()->db->createCommand()->select('id_user,name')->from('pkg_sip')
                ->where(['in','name',array_unique($names)])->queryAll();
            foreach ($list as $sip) $allowed[$sip['id_user']][$sip['name']] = $sip['name'];
        }
        foreach ($rows as &$row) {
            $agent = $calls[$row['live_uid']] ?? '';
            if ($row['state'] === 'active' && $row['route_type'] && isset($allowed[$row['owner']][$agent])) {
                $row['agent'] = $allowed[$row['owner']][$agent];
                $row['stage'] = 'Connected';
                $row['outcome'] = 'On call';
            }
            unset($row['live_uid'], $row['owner']);
        }
    }
}
