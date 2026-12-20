/**
 * Classe que define o form de "Campaign"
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
 * 28/07/2020
 */
Ext.define('MBilling.view.campaignDashboard.List', {
    extend: 'Ext.ux.grid.Panel',
    alias: 'widget.campaigndashboardlist',
    store: 'CampaignDashBoard',
    refreshTime: 5,
    fieldSearch: 'name',
    initComponent: function() {
        var me = this;
        me.selModel = {mode: 'SINGLE', allowDeselect: false};
        me.buttonCsv = false;
        me.allowPrint = false;
        me.allowCreate = false;
        me.allowDelete = false;
        me.buttonCleanFilter = false;
        me.buttonUpdateLot = false;
        me.refreshTime = (localStorage && localStorage.getItem('campaignDashBoardRefresh')) || me.refreshTime;
        me.extraButtons = [{
            text: t('Start campaign'),
            iconCls: 'play',
            itemId: 'ctlStart', disabled: true, handler: 'onStartCampaign'
        }, {
            text: t('Pause'),
            iconCls: 'pause',
            itemId: 'ctlPause', disabled: true, handler: 'onPauseCampaign'
        }, {
            text: t('Resume'),
            iconCls: 'play',
            itemId: 'ctlResume', disabled: true, handler: 'onResumeCampaign'
        }, {
            text: t('Stop'),
            iconCls: 'stop',
            itemId: 'ctlStop', disabled: true, handler: 'onStopCampaign'
        }, {
            xtype: 'numberfield',
            field: 'jmlhBrg',
            fieldLabel: t('Refresh rate'),
            editable: false,
            minValue: 5,
            labelWidth: 90,
            width: 150,
            selectOnFocus: true,
            allowDecimals: true,
            decimalPrecision: 2,
            value: me.refreshTime,
            listeners: {
                change: function(field) {
                    if (field.value > 0) {
                        me.refreshTime = field.value;
                        localStorage.setItem('campaignDashBoardRefresh', field.value);
                    };
                }
            }
        }];
        me.columns = [{
            header: t('Username'), dataIndex: 'idUserusername', width: 145,
            hidden: !App.user.isAdmin, hideable: App.user.isAdmin, renderer: Ext.String.htmlEncode
        }, {
            header: t('ID'),
            dataIndex: 'id',
            flex: 1,
            hidden: true,
            hideable: App.user.isAdmin
        }, {
            header: t('Campaign'), dataIndex: 'name', flex: 2, minWidth: 150,
            renderer: Ext.String.htmlEncode
        }, {
            header: t('Run status'), dataIndex: 'runStatus', width: 105
        }, {
            header: 'Progress', dataIndex: 'runProgress', minWidth: 155, flex: 2,
            renderer: function (value, meta, record) {
                if (!record.get('runId')) return '—';
                var total = Number(record.get('callsTotalNumbers')) || 0,
                    done = Math.max(0, total - record.get('callsRemaningToDial') - (Number(record.get('runCancelled')) || 0)),
                    pct = Math.min(100, Math.max(0, Number(value) || 0));
                return done + ' / ' + total + ' · ' + pct + '%' +
                    '<div style="height:4px;background:#e3e9ef;border-radius:2px">' +
                    '<div style="height:100%;background:#087e77;width:' + pct + '%"></div></div>';
            }
        }, {
            header: 'Remaining', dataIndex: 'callsRemaningToDial', width: 104
        }, {
            header: 'Cancelled', dataIndex: 'runCancelled', width: 96
        }, {
            header: 'In flight', tooltip: 'Active attempts, including calls waiting for an answer',
            dataIndex: 'runActive', width: 82
        }, {
            header: t('Answered'), dataIndex: 'runAnswered', width: 94
        }, {
            header: t('Failed'), dataIndex: 'runFailed', width: 74
        }, {
            header: 'Retries', dataIndex: 'runRetries', width: 75
        }, {
            header: 'Est. finish', dataIndex: 'runEta', width: 135,
            tooltip: 'Local time based on average progress including pauses. Available after one minute and three completed contacts.',
            renderer: function (seconds, meta, record) {
                if (record.get('runStatus') !== 'running' || !(seconds > 0)) return '—';
                return '~ ' + Ext.Date.format(new Date(Date.now() + seconds * 1000), 'd M H:i');
            }
        }, {
            header: 'Total sell', dataIndex: 'voiceSpent', width: 102
        }, {
            header: 'Pause at', dataIndex: 'voiceBudget', width: 102,
            renderer: function (value) { return Number(value) > 0 ? value : 'Off'; }
        }, {
            header: 'Run message', dataIndex: 'runError', minWidth: 190, flex: 2,
            renderer: function (value, meta) {
                var message = Ext.String.htmlEncode(value || '');
                meta.tdAttr = 'title="' + message + '"';
                return message;
            }
        }];
        me.sessionLoad = Ext.create('Ext.util.DelayedTask', function() {
            if (me.destroyed || !me.module.isVisible(true)) return;
            if (document.hidden || me.store.isLoading()) return me.onActivateModule();
            var current = me.getSelectionModel().getSelection()[0];
            me.store.load({
                callback: function (records, operation, success) {
                    if (!success || !current || me.destroyed || me.getSelectionModel().hasSelection()) return;
                    var updated = me.store.getById(current.getId());
                    if (updated) me.getSelectionModel().select(updated, false, true);
                }
            });
        }, me);
        me.callParent(arguments);
        me.mon(me.store, 'load', me.onLoadStore, me);
        me.on('select', function (sm, row) {
            me.updateControls(row);
            if (me.report && me.report.campaignId !== row.getId()) me.showReport('all', row);
        });
    },
    showReport: function (mode, row, run) {
        row = row || this.getSelectionModel().getSelection()[0];
        if (this.report) this.report.inspect(row, run, mode);
    },
    updateControls: function (row) {
        var me = this, state = row && row.get('runStatus'),
            running = state === 'running' || state === 'queued', paused = state === 'paused';
        Ext.Object.each({Start: !running && !paused && !(row && Number(row.get('runActive'))),
            Pause: running, Resume: paused, Stop: running || paused}, function (key, enabled) {
            var btn = me.down('#ctl' + key);
            if (btn) btn.setDisabled(!row || !enabled || me.module.allowUpdate === false);
        });
    },
    syncReport: function () {
        var report = this.report, store = this.store;
        if (!report || this.destroyed) return;
        var row = store.getById(report.campaignId) || store.first();
        this.updateControls(row);
        if (row) this.getSelectionModel().select(row, false, true);
        if (!row || report.campaignId !== row.getId() || Number(report.runId || 0) !== Number(row.get('runId') || 0)) report.inspect(row, null, 'all');
    },
    onLoadStore: function() {
        var me = this;
        me.syncReport();
        me.onDeactivateModule();
        me.onActivateModule();
    },
    onRender: function() {
        var me = this;
        if (Ext.isObject(me.module)) {
            me.module.on('activate', me.onActivateModule, me);
            me.on('afterrender', function () {
                me.report = MBilling.view.campaignDashboard.RunMonitor.attach(me.module);
                me.syncReport();
            }, me, {single: true});
            me.module.on('deactivate', me.onDeactivateModule, me);
            me.module.on('close', me.onCloseModule, me);
        };
        me.callParent(arguments);
    },
    onActivateModule: function() {
        this.sessionLoad && this.sessionLoad.delay(Math.max(5, Number(this.refreshTime) || 5) * 1000);
    },
    onDeactivateModule: function() {
        this.sessionLoad && this.sessionLoad.cancel();
    },
    onCloseModule: function() {
        this.onDeactivateModule();
        this.sessionLoad = null;
    }
});
