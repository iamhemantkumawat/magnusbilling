/**
 * Classe que define o panel de "Campaign"
 *
 * MagnusSolution.com <info@magnussolution.com>
 * 17/08/2012
 */
Ext.define('MBilling.view.campaignSend.Module', {
    extend: 'Ext.form.Panel',
    requires: ['MBilling.view.campaignDashboard.RunMonitor'],
    alias: 'widget.campaignsendmodule',
    controller: 'campaignsend',
    resizable: false,
    autoShow: true,
    header: false,
    requires: ['MBilling.view.campaign.Combo', 'MBilling.view.phoneBook.Combo'],
    tbar: [{text: 'Run saved voice campaign', handler: function () {
        var win = Ext.create('Ext.window.Window', {
            title: 'Use a different phonebook for this run', modal: true, width: 480,
            layout: 'fit', items: [{xtype: 'form', bodyPadding: 15, defaults: {anchor: '100%', allowBlank: false},
                items: [
                    {xtype: 'campaigncombo', name: 'saved', fieldLabel: 'Campaign'},
                    {xtype: 'phonebookcombo', name: 'book', fieldLabel: 'Phonebook'},
                    {xtype: 'component', html: 'Only this list will be used. Saved lists stay unchanged. Only eligible, consented contacts will be queued.'}
                ]}],
            buttons: [{text: 'Cancel', handler: function () { win.close(); }},
                {text: 'Start this run', handler: function (button) {
                    var form = win.down('form').getForm();
                    if (!form.isValid()) return;
                    var id = form.findField('saved').getValue(), book = form.findField('book').getValue();
                    if (!id || !book) return;
                    button.disable();
                    Ext.Ajax.request({url: 'index.php/campaign/startCampaign', method: 'POST',
                        params: {id: id, run_phonebook: book},
                        callback: function (opts, ok, response) {
                            var data = Ext.decode(response.responseText, true) || {};
                            if (!win.destroyed) button.enable();
                            if (ok && data.success && !win.destroyed) {
                                win.close();
                                if (data.run) return MBilling.view.campaignDashboard.RunMonitor.open(id, data.run.id);
                            }
                            Ext.Msg.alert('Quick Campaign', Ext.String.htmlEncode(data.msg || data.message ||
                                (ok && data.success ? 'Campaign queued.' : 'Check campaign, account and eligible contacts.')));
                        }});
                }}]
        });
        win.show();
    }}],
    initComponent: function() {
        var me = this;
        me.items = [{
            xtype: 'form',
            reference: 'campaignSendPanel',
            margin: '10 10 10 10',
            autoShow: true,
            closable: false,
            resizable: false,
            bodyPadding: 10,
            defaultType: 'textfield',
            defaults: {
                labelAlign: 'right',
                labelWidth: 150,
                width: 280,
                allowBlank: false,
                msgTarget: 'side',
                enableKeyEvents: true,
                plugins: 'markallowblank',
                anchor: '100%'
            },
            items: [{
                xtype: 'campaignsendcombo',
                name: 'type',
                fieldLabel: t('Campaign type')
            }, {
                xtype: 'textarea',
                name: 'sms_text',
                fieldLabel: t('SMS Text'),
                height: 100,
                anchor: '100%',
                allowBlank: true,
                hidden: true
            }, {
                xtype: 'filefield',
                emptyText: 'Select an audio file',
                name: 'audio_path',
                fieldLabel: t('Audio file'),
                buttonText: '',
                buttonConfig: {
                    iconCls: 'upload-icon'
                },
                buttonText: t('Select audio'),
                allowBlank: true,
                hidden: true
            }, {
                xtype: 'filefield',
                emptyText: 'Select an csv file',
                name: 'csv_path',
                fieldLabel: t('CSV file'),
                allowBlank: true,
                hidden: true
            }, {
                xtype: 'textarea',
                name: 'numbers',
                fieldLabel: t('Numbers'),
                height: 100,
                anchor: '100%',
                allowBlank: true,
                hidden: true
            }, {
                xtype: 'datefield',
                name: 'startingdate',
                fieldLabel: t('Date'),
                format: 'Y-m-d',
                value: new Date(),
                allowBlank: true,
                hidden: true
            }, {
                xtype: 'timefield',
                name: 'startingtime',
                fieldLabel: t('Hour'),
                format: 'H:i',
                value: '00:00',
                allowBlank: true,
                hidden: true
            }],
            bbar: [{
                width: '150px',
                text: t('Send'),
                tooltip: t('Send'),
                glyph: icons.disk,
                handler: 'onSendCampaign'
            }]
        }];
        me.callParent(arguments);
    }
});