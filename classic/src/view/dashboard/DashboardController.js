Ext.define('MBilling.view.dashboard.DashboardController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.dashboard',
    onHideView: function() {
        //
    },
    onRenderModule: function() {
        var me = this;
        if (App.user.isAdmin) {
            storeStatusSystem = Ext.create('MBilling.store.StatusSystem');
            storeStatusSystem.load({
                scope: me,
                callback: function(record) {
                    me.onUpdateDashboardNetWork(record)
                }
            });
            me.statusTimer = setInterval(function() {
                var panel = me.lookupReference('destinationPrefixes');
                if (panel && panel.isVisible(true)) me.loadDestinations(panel);
                storeStatusSystem.load({
                    scope: me,
                    callback: function(record) {
                        me.onUpdateDashboardNetWork(record)
                    }
                });
            }, 10000);
        }
    },
    destroy: function() {
        clearInterval(this.statusTimer);
        this.callParent(arguments);
    },
    selectPrefixPeriod: function(button) {
        var panel = this.lookupReference('destinationPrefixes'),
            weekly = button.getItemId() === 'prefixWeek';
        if (!!panel.prefixWeekly === weekly) return;
        panel.prefixWeekly = weekly;
        panel.down('#prefixDate').setVisible(!weekly);
        panel.down('#prefixToday').setVisible(!weekly);
        this.refreshPrefixPeriod(panel);
    },
    selectPrefixDay: function(control) {
        var panel = this.lookupReference('destinationPrefixes');
        panel.prefixDay = control.isXType('datefield') ? control.getValue() : null;
        this.refreshPrefixPeriod(panel);
    },
    refreshPrefixPeriod: function(panel) {
        panel.nextPrefixRefresh = 0;
        panel.loadingPrefixes = false;
        panel.update('Loading…');
        this.loadDestinations(panel);
    },
    loadDestinations: function(panel) {
        var me = this;
        if (!panel.rendered || panel.loadingPrefixes || Date.now() < panel.nextPrefixRefresh) return;
        var request = panel.loadingPrefixes = {};
        var day = panel.prefixDay && Ext.Date.format(panel.prefixDay, 'Y-m-d');
        Ext.Ajax.request({
            url: 'index.php/callSummaryDayPrefix/topDestinations',
            method: 'POST',
            params: panel.prefixWeekly ? {period: 'week'} : (day ? {day: day} : {}),
            callback: function(options, ok, response) {
                if (panel.destroyed || me.destroyed || panel.loadingPrefixes !== request) return;
                panel.loadingPrefixes = false;
                panel.nextPrefixRefresh = Date.now() + 60000;
                var data = ok && Ext.decode(response.responseText, true);
                if (!data || !data.success || !Ext.isArray(data.rows)) {
                    panel.update('Destination summary unavailable.');
                    return;
                }
                if (panel.prefixWeekly) {
                    panel.update(me.destinationBars(data.rows, false, true));
                    return;
                }
                var picker = panel.down('#prefixDate');
                picker.setMaxValue(Ext.Date.parse(data.today, 'Y-m-d'));
                picker.setValue(Ext.Date.parse(data.day, 'Y-m-d'));
                panel.update(me.destinationBars(data.rows, data.day === data.today));
            }
        });
    },
    destinationBars: function(rows, today, weekly) {
        var total = rows.length ? Number(rows[0].total) : 0,
            remaining = total,
            html = '<div style="margin-bottom:16px">Answered calls' + (weekly ? ' · Last 7 days' : (today ? ' · ' + t('Today') : '')) + '</div>';
        if (!total) return html + 'No answered calls with a prefix for this period.';
        function bar(label, calls, color) {
            var share = 100 * calls / total,
                percent = share < 0.1 ? '&lt;0.1' : String(Math.round(share * 10) / 10);
            return '<div style="margin-bottom:14px">' +
                '<div style="display:flex;align-items:baseline;gap:8px;margin-bottom:5px">' +
                '<span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' +
                Ext.String.htmlEncode(label) + '</span><span>' + Ext.util.Format.number(calls, '0,000') +
                ' &nbsp; <b>' + percent + '%</b></span></div>' +
                '<div style="background:#e5e9ec;height:10px;border-radius:3px;overflow:hidden">' +
                '<div style="height:100%;background:' + color + ';width:' + share + '%"></div></div></div>';
        }
        Ext.Array.each(rows, function(row) {
            var calls = Number(row.calls);
            remaining -= calls;
            html += bar((row.destination || 'Unknown') + ' (' + row.prefix + ')', calls, '#176ba7');
        });
        if (remaining > 0) html += bar('Others', remaining, '#758492');
        return html;
    },
    toggleCallsChart: function(chart, tool) {
        var me = this,
            view = me.getView();
        Ext.suspendLayouts();
        if (me.maximizedCallsChart) {
            chart.setUserCls(me.callsChartCls);
            chart.setHeight(me.callsChartHeight);
            Ext.each(me.hiddenDashboardItems, function(item) {
                if (!item.destroyed) {
                    item.show();
                }
            });
            me.maximizedCallsChart = null;
            me.hiddenDashboardItems = null;
            tool.setType('maximize');
            tool.setTooltip(t('Maximize'));
        } else {
            me.callsChartHeight = chart.getHeight();
            me.callsChartCls = chart.getUserCls();
            chart.setUserCls('big-100 small-100');
            me.hiddenDashboardItems = [];
            view.items.each(function(item) {
                if (item !== chart && !item.hidden) {
                    me.hiddenDashboardItems.push(item);
                    item.hide();
                }
            });
            me.maximizedCallsChart = chart;
            me.onDashboardResize();
            tool.setType('restore');
            tool.setTooltip(t('Restore'));
        }
        Ext.resumeLayouts(true);
    },
    onDashboardResize: function() {
        var me = this,
            view = me.getView();
        if (me.maximizedCallsChart && view.body) {
            me.maximizedCallsChart.setHeight(Math.max(250, view.body.getHeight() - 30));
        }
    },
    onUpdateDashboardNetWork: function(record) {
        var me = this;
        //cpu
        me.lookupReference('cpuMediaUso').update('<span class="x-fa fa-hdd-o "> &nbsp;' + t('CPU actual usage') + ': ' + record[0].data.cpuPercent + '% </span> &nbsp;&nbsp;&nbsp;&nbsp;<span class="x-fa fa-hdd-o" style="text-align: right;"> ' + t('Load Average') + ': ' + record[0].data.cpuMediaUso + '%</span>');
        me.lookupReference('cpuPercent').setValue(record[0].data.cpuPercent / 100);
        if (record[0].data.disk_perc > 90) {
            me.lookupReference('diskFree').update('<span class="x-fa fa-server"><font color=red>&nbsp; <b>Disk Avail ' + record[0].data.disk_free + 'G. ' + record[0].data.disk_perc + '% USED</b></font></span>');
        } else {
            me.lookupReference('diskFree').update('<span class="x-fa fa-server">&nbsp; Disk Avail ' + record[0].data.disk_free + 'G</span>');
        }
        me.lookupReference('diskPerc').setValue(record[0].data.disk_perc / 100);
        //memory
        me.lookupReference('memTotal').update(record[0].data.memTotal + '&nbsp;GB ');
        me.lookupReference('memUsed').update(record[0].data.memUsed + '&nbsp;GB ');
        me.lookupReference('uptime').update(record[0].data.uptime);
        //
        imageContainerHeight = me.lookupReference('totalusersdiv').height;
        userstpl = '<div class="weather-image-container" style="height: ' + imageContainerHeight + 'px;"><img src="resources/images/icons/users-icon.png" style="height: ' + imageContainerHeight * 0.6 + 'px;" alt="' + t('Active users') + '"/></div>' + '<div class="weather-details-container">' + '<div>' + record[0].data.totalActiveUsers + '</div>' + '<div>' + t('Active users') + '</div>' + '</div>'
        me.lookupReference('totalusersdiv').update(userstpl);
        userstpl = '<div class="weather-image-container" style="height: ' + imageContainerHeight + 'px;"><img src="resources/images/icons/profit-icon.png" style="height: ' + imageContainerHeight * 0.6 + 'px;" alt="' + t('Month profit') + '"/></div>' + '<div class="weather-details-container">' + ' <div>' + App.user.currency + ' ' + record[0].data.monthprofit + '</div>' + '<div>' + t('Month profit') + '</div>' + '</div>'
        me.lookupReference('monthprofitdiv').update(userstpl);
        userstpl = '<div class="weather-image-container" style="height: ' + imageContainerHeight + 'px;"><img src="resources/images/icons/calls-icon.png" style="height: ' + imageContainerHeight * 0.6 + 'px;" alt="' + t('Today peak') + '"/></div>' + '<div class="weather-details-container">' + ' <div>' + ' ' + record[0].data.maximumcc + '</div>' + '<div>' + t('Today peak') + '</div>' + '</div>'
        me.lookupReference('maximumcc').update(userstpl);
        userstpl = '<div class="weather-image-container" style="height: ' + imageContainerHeight + 'px;"><img src="resources/images/icons/profit-icon.png" style="height: ' + imageContainerHeight * 0.6 + 'px;" alt="' + t('Month refill') + '"/></div>' + '<div class="weather-details-container">' + ' <div>' + App.user.currency + ' ' + record[0].data.monthRefill + '</div>' + '<div>' + t('Month refill') + '</div>' + '</div>'
        me.lookupReference('totalrefill').update(userstpl);
    }
});