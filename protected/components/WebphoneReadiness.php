<?php

/** Parse read-only Asterisk AMI command responses without exposing server details. */
class WebphoneReadiness
{
    public static function proxyEnabled()
    {
        return is_file('/etc/asterisk/mbilling-websocket-proxy');
    }

    public static function check($http, $websocket, $sipWebsocket)
    {
        foreach ([$http, $websocket, $sipWebsocket] as $response) {
            if (!is_array($response) || empty($response['data'])) {
                return 'unavailable';
            }
        }
        if (!preg_match('/^res_http_websocket\.so\s+.*\bRunning\b/m', $websocket['data'])
            || !preg_match('/^res_pjsip_transport_websocket\.so\s+.*\bRunning\b/m', $sipWebsocket['data'])) {
            return 'modules';
        }
        $proxy = self::proxyEnabled() && preg_match('/^(?:HTTP )?Server Enabled and Bound to 127[.]0[.]0[.]1:8088\s*$/m', $http['data']);
        if ((!$proxy && !preg_match('/^HTTPS Server Enabled and Bound to [^\r\n]+:8089\s*$/m', $http['data']))
            || !preg_match('~^/ws\s+=>~m', $http['data'])) {
            return 'https';
        }
        return 'ready';
    }
}
