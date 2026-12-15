Ext.define('MBilling.view.campaignHistory.Module', {
    extend: 'Ext.container.Container',
    alias: 'widget.campaignhistorymodule',
    requires: ['MBilling.view.campaignDashboard.RunMonitor'],
    layout: 'fit',
    initComponent: function () {
        this.callParent(arguments);
        MBilling.view.campaignDashboard.RunMonitor.attach(this, true);
    }
});
