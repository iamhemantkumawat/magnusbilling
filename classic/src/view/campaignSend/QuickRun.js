Ext.define('MBilling.view.campaignSend.QuickRun', {
    extend: 'Ext.panel.Panel',
    alias: 'widget.quickrunmodule',
    requires: ['MBilling.view.campaignDashboard.RunMonitor', 'MBilling.view.campaign.Combo', 'MBilling.view.phoneBook.Combo'],
    layout: 'border',
    initComponent: function () {
        var me = this, version = 0, csv = null, ready = false;
        function field(id) { return me.down('#' + id); }
        function reset() {
            version++;
            ready = false;
            field('start').disable();
            field('preview').getStore().removeAll();
            field('breakdown').hide();
            field('preview').setTitle('Select a campaign and list to preview contacts');
        }
        function update() {
            if (!me.rendered) return;
            reset();
            var upload = field('source').getValue() === 'csv';
            field('book').setVisible(!upload);
            field('file').setVisible(upload);
            field('consent').setVisible(upload);
            field('hint').setVisible(upload);
            if (field('saved').getValue() && (upload ? csv : field('book').getValue())) send(false);
        }
        function readFile(input) {
            reset();
            csv = null;
            field('consent').setValue(false);
            var file = input.fileInputEl.dom.files[0], reader = new FileReader();
            if (!file) return;
            if (file.size > 524288 || !/\.csv$/i.test(file.name)) {
                return Ext.Msg.alert('CSV', 'Choose a CSV file up to 512 KB.');
            }
            reader.onload = function () {
                if (me.destroyed || input.fileInputEl.dom.files[0] !== file) return;
                csv = reader.result;
                if (!csv) return Ext.Msg.alert('CSV', 'The file is empty.');
                update();
            };
            reader.onerror = function () { Ext.Msg.alert('CSV', 'Cannot read this file.'); };
            reader.readAsText(file);
        }
        function send(start) {
            var token = ++version, id = field('saved').getValue(), params = {id: id};
            if (field('source').getValue() === 'csv') {
                params.run_csv = csv;
                params.confirm_consent = field('consent').getValue() ? 1 : 0;
                if (start && !params.confirm_consent) return;
            } else params.run_phonebook = field('book').getValue();
            if (start) me.setLoading('Starting campaign…');
            field('start').disable();
            Ext.Ajax.request({url: 'index.php/campaign/' + (start ? 'startCampaign' : 'quickPreview'),
                method: 'POST', params: params, callback: function (opts, ok, response) {
                    if (me.destroyed) return;
                    if (start) me.setLoading(false);
                    if (token !== version) return;
                    var data = Ext.decode(response.responseText, true) || {};
                    if (!ok || !data.success) {
                        reset();
                        return Ext.Msg.alert('Run Saved Campaign', Ext.String.htmlEncode(data.msg || data.message || 'Check the list and campaign.'));
                    }
                    if (start) {
                        reset();
                        return MBilling.view.campaignDashboard.RunMonitor.open(id, data.run.id);
                    }
                    field('preview').getStore().loadData(data.rows);
                    field('preview').setTitle('Preview · ' + Number(data.total) + ' of ' + Number(data.input) +
                        ' eligible · Showing ' + data.rows.length + ' · Rechecked at start');
                    var counts = data.counts || {};
                    field('breakdown').update(['duplicate','invalid','inactive','missingConsent','optedOut','restricted']
                        .map(function (key, index) {
                            return ['Duplicates','Invalid','Inactive or future','Missing consent','Opted out','Restricted'][index] +
                                ' ' + (Number(counts[key]) || 0);
                        }).join(' &middot; '));
                    field('breakdown').setVisible(Number(data.excluded) > 0);
                    ready = data.total > 0;
                    field('start').setDisabled(!ready || (params.run_csv && !field('consent').getValue()));
                }});
        }
        me.items = [{xtype: 'panel', region: 'north', bodyPadding: 10, border: false, layout: 'anchor',
            defaults: {anchor: '100%', labelAlign: 'right', labelWidth: 140, maxWidth: 780}, items: [
                {xtype: 'campaigncombo', itemId: 'saved', emptyText: 'Select a campaign', fieldLabel: 'Saved campaign', listeners: {change: update}},
                {xtype: 'combo', itemId: 'source', fieldLabel: 'Numbers from', editable: false, queryMode: 'local',
                    store: [['book','Phonebook'],['csv','CSV file']], value: 'book', listeners: {change: update}},
                {xtype: 'phonebookcombo', itemId: 'book', emptyText: 'Select a phonebook', listeners: {change: update}},
                {xtype: 'component', hidden: true, itemId: 'hint', margin: '0 0 6 145', html: 'UTF-8 CSV · number,name (name optional) · Include country codes. Start saves a phonebook or reuses the last unchanged CSV list. Existing opt-outs still apply.'},
                {xtype: 'filefield', hidden: true, itemId: 'file', fieldLabel: 'CSV file', buttonText: 'Choose CSV', listeners: {change: readFile}},
                {xtype: 'component', hidden: true, itemId: 'breakdown', margin: '4 0 4 145'},
                {xtype: 'checkbox', hidden: true, itemId: 'consent', margin: '0 0 0 145', boxLabel: 'I confirm every imported contact has consented to voice calls.',
                    listeners: {change: function (box, value) { if (me.rendered && field('source').getValue() === 'csv') field('start').setDisabled(!ready || !value); }}}
            ]},
            {xtype: 'grid', itemId: 'preview', region: 'center', title: 'Select a campaign and list to preview contacts',
                store: {fields: ['number','name'], data: []}, columns: [
                    {text: 'Number', dataIndex: 'number', flex: 1, renderer: Ext.util.Format.htmlEncode},
                    {text: 'Name', dataIndex: 'name', flex: 1, renderer: Ext.util.Format.htmlEncode}
                ], bbar: [
                    {text: 'Start campaign', iconCls: 'x-fa fa-play', itemId: 'start', disabled: true, handler: function () { if (ready) send(true); }},
                    {xtype: 'tbtext', text: 'Only this run uses the selected list.'}]}];
        me.callParent(arguments);
    }
});
