Ext.define('MBilling.view.campaignDashboard.RunMonitor', {
    singleton: true,
    open: function (campaign, run) {
        var main = Ext.ComponentQuery.query('main')[0], target;
        if (main) Ext.each(main.query('treepanel'), function (tree) {
            var store = tree.getStore();
            target = store && store.getNodeById && store.getNodeById('children-campaigndashboard');
            if (target) return false;
        });
        if (!target) return Ext.Msg.alert('Campaign started', 'Open Campaigns Dashboard to see run progress.');
        main.getController().createTabStandard(null, target);
        var list = main.down('campaigndashboardlist');
        if (!list) return;
        function selectRun() {
            if (list.destroyed) return;
            var row = list.store.getById(Number(campaign));
            if (row) {
                list.getSelectionModel().select(row, false, true);
                list.showReport('active', row, run);
            } else {
                Ext.Msg.alert('Campaign started', 'Find your campaign in the dashboard to see run progress.');
            }
        }
        if (list.store.isLoading()) list.mon(list.store, 'load', selectRun, list, {single: true});
        else list.store.load({callback: selectRun});
    },
    attach: function (module, historyView) {
        var campaign, run, pinned = false, lastHistory = 0, admin = !!App.user.isAdmin;
        var labels = {all: 'All numbers', active: 'Live calls', one: 'Pressed 1', responses: 'All keys',
            routes: 'Transfers', failed: 'Failed', pending: 'Waiting', answered: 'Answered'};
        if (admin && !historyView) labels.network = 'All live campaigns';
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
            if (id === 'runs') {
                lastHistory = 0;
                history += step;
                pinned = history > 0;
                run = null;
                if (mode === 'network') return choose('all');
                page = 0;
            }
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
                        panel.getStore().removeAll();
                        win.down('#contacts').getStore().removeAll();
                        panel.down('#page').setText('Report unavailable');
                        return;
                    }
                    panel.getStore().loadData(data.rows);
                    panel.down('#prev').setDisabled(index === 0);
                    panel.down('#more').setDisabled(!data.more);
                    panel.down('#page').setText('Page ' + (index + 1));
                    if (done) done(panel);
                }});
        }
        function refresh(clear) {
            if ((!historyView && !campaign && mode !== 'network') || win.destroyed) return;
            if (clear) {
                var contactsPanel = win.down('#contacts');
                contactsPanel.getStore().removeAll();
                contactsPanel.down('#prev').disable();
                contactsPanel.down('#more').disable();
            }
            var token = ++version;
            function detail() {
                win.down('#contacts').setTitle(mode === 'network' ? 'Live calls across campaigns' :
                    'Run ' + Number(run) + ' · ' + labels[mode]);
                request('contacts','runDetails',{id_run: run || 0, mode: mode, offset: page * 50}, page, token);
            }
            if (mode === 'network') return detail();
            if (!historyView) {
                if (Number(run) > 0) return detail();
                win.down('#contacts').setTitle('No runs yet');
                return;
            }
            if (run && lastHistory) return detail();
            request('runs','runHistory',{id: 0, offset: history * 25}, history, token, function (panel) {
                lastHistory = Date.now();
                var store = panel.getStore(), row = (pinned && store.findRecord('id', String(run), 0, false, true, true)) || store.first();
                if (!row) {
                    run = null;
                    win.down('#contacts').getStore().removeAll();
                    win.down('#contacts').setTitle('No runs yet');
                    return;
                }
                panel.getSelectionModel().select(row, false, true);
                if (run && Number(run) !== Number(row.get('id'))) page = 0;
                run = row.get('id');
                detail();
            });
        }
        var runs = grid('runs', [
            ['id','Run',65],['campaign','Campaign',155],['started_at','Started',165],['status','Status'],['total_numbers','Contacts'],
            ['queued_count','Dialed'],['active_count','In flight'],['answered_count','Answered'],
            ['failed_attempts','Failed attempts',130],['failed_count','Final failures',115],
            ['remaining_count','Remaining'],['cancelled_count','Cancelled'],['excluded_count','Excluded'],['responses','Key responses',125],['routed','Route attempts',135],
            ['voice_spent','Total sell',125],['retry_count','Retries']
        ], '38%');
        if (admin) {
            runs.store.fields.unshift('username');
            runs.columns.unshift({text: 'User', dataIndex: 'username', width: 125, sortable: false,
                renderer: Ext.util.Format.htmlEncode});
        }
        runs.tbar = [{text: 'Refresh history', handler: function () {
            lastHistory = 0;
            refresh(true);
        }}];
        runs.minHeight = 138;
        runs.title = 'Run history · Select a row to inspect contacts';
        runs.listeners = {itemclick: function (g, row) {
            pinned = true;
            run = row.get('id');
            choose(mode === 'network' || mode === 'active' ? 'all' : mode);
        }};
        var columns = [['destination','Number',155],['stage','Call status',140],['digits','Keys',70],
            ['agent','Connected SIP',155],['route_type','Route',85],['target_name','Destination',160],
            ['outcome','Transfer result',135],['attempted','Last dial',158],['attempts','Attempts',80],['route_result','Detail',130]];
        if (admin) {
            columns.unshift(['username','User',115],['campaign','Campaign',145]);
            columns.splice(6,0,['trunk','Trunk',130]);
        }
        var contacts = grid('contacts', columns);
        contacts.minHeight = 164;
        contacts.title = 'Call activity';
        function choose(value) {
            mode = value;
            page = 0;
            win.down('#contactFilter').setValue(mode);
            Ext.each(win.query('button[reportMode]'), function (btn) {
                btn.toggle(btn.reportMode === mode, true);
            });
            refresh(true);
        }
        var shortcuts = ['active','one','responses','routes'];
        if (admin && !historyView) shortcuts.unshift('network');
        var buttons = shortcuts.map(function (key) {
            return {text: labels[key], reportMode: key, enableToggle: true,
                handler: function () { choose(key); }};
        });
        buttons.push('->', {xtype: 'combo', itemId: 'contactFilter', width: 185,
            editable: false, queryMode: 'local', value: 'all', valueField: 'field1', displayField: 'field2',
            store: Object.keys(labels).map(function (key) { return [key,labels[key]]; }),
            listeners: {select: function (box) { choose(box.getValue()); }}});
        contacts.tbar = {enableOverflow: true, items: buttons};
        // The Home dashboard also registers the generic container alias.
        win = module.add(Ext.create('Ext.container.Container', {
            region: historyView ? 'center' : 'south', split: !historyView, height: historyView ? undefined : '65%', minHeight: 175,
            layout: 'border', items: historyView ? [runs, contacts] : [contacts],
            listeners: {destroy: function () { clearTimeout(timer); version++; }}
        }));
        win.inspect = function (row, selectedRun, filter) {
            version++;
            campaign = win.campaignId = row && row.getId();
            run = win.runId = selectedRun || (row && row.get('runId'));
            pinned = false;
            lastHistory = 0;
            mode = filter || 'all';
            if (mode === 'all' && row && (Number(row.get('runActive')) || row.get('runStatus') === 'running')) mode = 'active';
            history = page = 0;
            win.down('#contactFilter').setValue(mode);

            win.down('#contacts').setTitle('Contact details');
            Ext.each(['contacts'], function (id) {
                var grid = win.down('#' + id);
                grid.getStore().removeAll();
                grid.down('#prev').disable();
                grid.down('#more').disable();
                grid.down('#page').setText('');
            });
            choose(mode);
        };
        function tick() {
            if (win.destroyed) return;
            if (!pending && !document.hidden && win.isVisible(true)) refresh(false);
            var list = module.down('campaigndashboardlist');
            timer = setTimeout(tick, Math.max(5, Number(list && list.refreshTime) || 5) * 1000);
        }
        if (historyView) refresh(true);
        else timer = setTimeout(tick, 5000);
        return win;
    }
});
