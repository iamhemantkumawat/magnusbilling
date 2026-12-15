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
    onHistory: function () {
        var row = this.list.getSelectionModel().getSelection()[0];
        if (!row) return Ext.Msg.alert('Campaign', 'Select a campaign first.');
        MBilling.view.campaignDashboard.RunMonitor.open(row.get('id'), row.get('runId'));
    },
    alias: 'controller.campaigndashboard',

    onLiveDetails: function () { this.showRunDetails('live'); },
    onKeyDetails: function () { this.showRunDetails('keys'); },
    showRunDetails: function (mode) {
        var record = this.list.getSelectionModel().getSelection()[0],
            run = record && record.get('runId'), keys = mode === 'keys', offset = 0,
            timer, busy = false, win;
        if (!run) {
            Ext.Msg.alert('Campaign', 'Select a campaign with a run.');
            return;
        }
        function loadPage(next) {
            if (busy || win.destroyed) return;
            busy = true;
            Ext.Ajax.request({
                url: 'index.php/campaign/runDetails', method: 'POST',
                params: {id_run: run, mode: mode, offset: next},
                callback: function (options, ok, response) {
                    busy = false;
                    if (win.destroyed) return;
                    var data = ok && Ext.decode(response.responseText, true);
                    if (!data || !data.success || !Ext.isArray(data.rows)) {
                        win.close();
                        Ext.Msg.alert('Campaign', 'Could not load run details.');
                        return;
                    }
                    offset = next;
                    win.down('grid').getStore().loadData(data.rows);
                    win.down('#prev').setDisabled(!offset);
                    win.down('#more').setDisabled(!data.more);
                    win.down('#page').setText('Page ' + (1 + offset / 50));
                }
            });
        }
        win = Ext.create('Ext.window.Window', {
            title: (keys ? 'Keypresses' : 'In-flight attempts') + ' · Run ' + Number(run),
            width: Math.min(660, Ext.Element.getViewportWidth()), height: 425, modal: true, layout: 'fit',
            items: [{xtype: 'grid', emptyText: keys ? 'No keypresses recorded' : 'No attempts in flight',
                store: {fields: ['destination','attempted','attempts','key_path','prompt_key','followup_key'], data: []},
                columns: {defaults: {sortable: false}, items: [
                    {text: 'Number', dataIndex: 'destination', flex: 2, renderer: Ext.String.htmlEncode},
                    {text: 'Attempt started', dataIndex: 'attempted', flex: 2},
                    {text: 'Attempt', dataIndex: 'attempts', hidden: keys, hideable: false},
                    {text: 'Key path', dataIndex: 'key_path', hidden: !keys, hideable: false},
                    {text: 'Audio 1', dataIndex: 'prompt_key', hidden: !keys, hideable: false},
                    {text: 'Audio 2', dataIndex: 'followup_key', hidden: !keys, hideable: false}
                ]}, columnLines: true
            }],
            bbar: [{text: 'Previous', itemId: 'prev', disabled: true, handler: function () { loadPage(offset - 50); }},
                {xtype: 'tbtext', itemId: 'page'}, '->',
                {text: 'Next', itemId: 'more', disabled: true, handler: function () { loadPage(offset + 50); }}],
            listeners: {destroy: function () { clearInterval(timer); }}
        });
        win.show();
        loadPage(0);
        timer = setInterval(function () { loadPage(offset); }, 5000);
    },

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
                        MBilling.view.campaignDashboard.RunMonitor.open(selected.get('id'), response.run.id);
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
    onStopCampaign: function () { this.runAction('stop'); },
    formHidden: true
});
