Ext.define('MBilling.view.campaignDashboard.RunMonitor', {
    singleton: true,
    open: function (campaign, run) {
        var win, timer, version = 0, pending = 0, history = 0, page = 0, mode = 'all';
        function grid(id, columns, size) {
            return {
                xtype: 'grid', itemId: id, columnLines: true, region: size ? 'north' : 'center',
                height: size, split: !!size, emptyText: 'No matching records',
                store: {fields: columns.map(function (c) { return c[0]; }), data: []},
                columns: columns.map(function (c) {
                    return {dataIndex: c[0], text: c[1], width: c[2] || 95, sortable: false,
                        renderer: function (v) { return Ext.String.htmlEncode(v == null ? '' : String(v)); }};
                }),
                bbar: [{text: 'Previous', itemId: 'prev', disabled: true, handler: function () { move(id,-1); }},
                    {xtype: 'tbtext', itemId: 'page'}, '->',
                    {text: 'Next', itemId: 'more', disabled: true, handler: function () { move(id,1); }}]
            };
        }
        function move(id, step) {
            if (id === 'runs') { history += step; run = null; page = 0; }
            else page += step;
            refresh(true);
        }
        function request(id, action, params, index, token, done) {
            pending++;
            Ext.Ajax.request({url: 'index.php/campaign/' + action, method: 'POST', params: params,
                callback: function (opts, ok, response) {
                    pending--;
                    if (win.destroyed || token !== version) return;
                    var data = ok && Ext.decode(response.responseText, true), panel = win.down('#' + id);
                    if (!data || !data.success || !Ext.isArray(data.rows)) {
                        win.close();
                        return Ext.Msg.alert('Campaign', 'Unable to load this report. Check access and try again.');
                    }
                    panel.getStore().loadData(data.rows);
                    panel.down('#prev').setDisabled(index === 0);
                    panel.down('#more').setDisabled(!data.more);
                    panel.down('#page').setText('Page ' + (index + 1));
                    if (done) done(panel);
                }});
        }
        function refresh(clear) {
            if (clear) win.down('#contacts').getStore().removeAll();
            var token = ++version;
            request('runs','runHistory',{id: campaign, offset: history * 25}, history, token, function (panel) {
                var store = panel.getStore(), row = store.findRecord('id', String(run), 0, false, true, true) || store.first();
                if (!row) {
                    win.down('#contacts').setTitle('No runs yet');
                    return;
                }
                panel.getSelectionModel().select(row, false, true);
                run = row.get('id');
                win.down('#contacts').setTitle('Run ' + Number(run) + ' · Latest attempt per contact');
                request('contacts','runDetails',{id_run: run, mode: mode, offset: page * 50}, page, token);
            });
        }
        var runs = grid('runs', [
            ['id','Run',65],['started_at','Started',165],['status','Status'],['total_numbers','Contacts'],
            ['queued_count','Dialed'],['active_count','In flight'],['answered_count','Answered'],
            ['failed_attempts','Failed attempts',130],['failed_count','Final failures',115],
            ['remaining_count','Remaining'],['responses','Key responses',125],['routed','Route attempts',135],
            ['voice_spent','Total sell',125],['retry_count','Retries']
        ], 240);
        runs.title = 'Run history · Select a row to inspect contacts';
        runs.listeners = {itemclick: function (g, row) {
            run = row.get('id'); page = 0; refresh(true);
        }};
        var contacts = grid('contacts', [
            ['destination','Number',175],['state','Contact status',140],['attempted','Last dial',170],
            ['attempts','Attempts'],['digits','Keys pressed',130],['route_type','Route'],
            ['route_id','Target ID'],['route_result','Route status',165]
        ]);
        contacts.tbar = [{xtype: 'combo', fieldLabel: 'Show', labelWidth: 45, width: 265,
            editable: false, queryMode: 'local', value: 'all', valueField: 'field1', displayField: 'field2',
            store: [['all','All contacts'],['active','In flight'],['pending','Pending'],['answered','Answered'],
                ['failed','Final failures'],['responses','Key responses'],['routes','Route attempts']],
            listeners: {select: function (box) { mode = box.getValue(); page = 0; refresh(true); }}},
            '->', {xtype: 'tbtext', text: 'Routing does not confirm pickup · Refreshes every 5 seconds'}];
        win = Ext.create('Ext.window.Window', {
            title: 'Campaign ' + Number(campaign) + ' · Run reports', layout: 'border', maximizable: true,
            width: Math.min(1500, Ext.Element.getViewportWidth()), height: Math.min(780, Ext.Element.getViewportHeight()),
            items: [runs, contacts], listeners: {destroy: function () { clearInterval(timer); version++; }}
        });
        win.show();
        refresh(true);
        timer = setInterval(function () { if (!pending && !win.destroyed && !win.hidden) refresh(false); }, 5000);
    }
});
