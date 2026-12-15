/**
 * Classe que define a lista de "CallShopCdr"
 *
 * =======================================
 * ###################################
 * MagnusBilling
 *
 * @package MagnusBilling
 * @author Adilson Leffa Magnus.
 * @copyright Copyright (C) 2005 - 2021 MagnusBilling. All rights reserved.
 * ###################################
 *
 * This software is released under the terms of the GNU Lesser General Public License v3
 * A copy of which is available from http://www.gnu.org/copyleft/lesser.html
 *
 * Please submit bug reports, patches, etc to https://github.com/magnussolution/magnusbilling7/issues
 * =======================================
 * Magnusbilling.org <info@magnussolution.com>
 * 01/10/2013
 */
Ext.define('MBilling.view.campaignDashboard.Controller', {
    extend: 'Ext.ux.app.ViewController',
    requires: ['MBilling.view.campaignDashboard.RunMonitor'],
    alias: 'controller.campaigndashboard',
    runAction: function (action) {
        var me = this,
            selected = me.list.getSelectionModel().getSelection()[0];

        if (! selected) {
            Ext.ux.Alert.alert(me.titleError, t('Please select one campaign'), 'notification');
            return;
        }

        var runId = selected.get('runId');
        if (action === 'start') {
            Ext.Ajax.request({
                url: 'index.php/campaign/startCampaign',
                params: {id: selected.get('id')},
                scope: me,
                callback: function () { me.list.store.load(); },
                failure: function (response) {
                    var result = Ext.decode(response.responseText, true) || {};
                    Ext.ux.Alert.alert(me.titleError, result[me.nameMsgRequest] || 'Campaign request failed.', 'error');
                },
                success: function (response) {
                    response = Ext.decode(response.responseText);
                    if (response.success && response.run) {
                        me.list.showReport('active', selected, response.run.id);
                    }
                    Ext.ux.Alert.alert(
                        response[me.nameSuccessRequest] ? me.titleSuccess : me.titleError,
                        response[me.nameMsgRequest],
                        response[me.nameSuccessRequest] ? 'success' : 'error'
                    );
                }
            });
            return;
        }

        if (! runId) {
            Ext.ux.Alert.alert(me.titleError, t('This campaign has no active run.'), 'notification');
            return;
        }

        Ext.Ajax.request({
            url: 'index.php/campaign/' + action + 'Campaign',
            params: {id_run: runId},
            scope: me,
            callback: function () { me.list.store.load(); },
            failure: function (response) {
                var result = Ext.decode(response.responseText, true) || {};
                Ext.ux.Alert.alert(me.titleError, result[me.nameMsgRequest] || 'Campaign request failed.', 'error');
            },
            success: function (response) {
                response = Ext.decode(response.responseText);
                Ext.ux.Alert.alert(
                    response[me.nameSuccessRequest] ? me.titleSuccess : me.titleError,
                    response[me.nameMsgRequest],
                    response[me.nameSuccessRequest] ? 'success' : 'error'
                );
            }
        });
    },

    onStartCampaign: function () { this.runAction('start'); },
    onPauseCampaign: function () { this.runAction('pause'); },
    onResumeCampaign: function () { this.runAction('resume'); },
    onStopCampaign: function () {
        var me = this, row = me.list.getSelectionModel().getSelection()[0];
        if (!row) return;
        var runId = row.get('runId');
        Ext.Msg.confirm('Stop campaign', 'Cancel remaining numbers for ' + Ext.String.htmlEncode(row.get('name')) +
            '? Calls already in progress may finish.', function (answer) {
                var current = !me.destroyed && me.list.getSelectionModel().getSelection()[0];
                if (answer === 'yes' && current && current.get('runId') === runId) me.runAction('stop');
            });
    },
    formHidden: true
});
