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
 * 28/10/2012
 */
Ext.define('MBilling.view.campaign.Form', {
    extend: 'Ext.ux.form.Panel',
    alias: 'widget.campaignform',
    bodyPadding: 0,
    fileUpload: true,
    initComponent: function () {
        var me = this;
        if (App.user.isAdmin) {
            me.fieldsHideUpdateLot = ['id_user', 'name', 'audio', 'audio_2', 'id_phonebook'];
        }

        me.extraButtonsForm = [{
            text: t('Check campaign'),
            iconCls: 'call',
            handler: 'onTestCampaign',
            disabled: false
        }];

        me.items = [{
            xtype: 'tabpanel',
            bbar: [{
                text: t('Back'), itemId: 'stepBack',
                handler: function (button) { me.moveStep(button.up('tabpanel'), -1); }
            }, '->', {
                xtype: 'tbtext', itemId: 'stepLabel'
            }, '->', {
                text: t('Next'), itemId: 'stepNext',
                handler: function (button) { me.moveStep(button.up('tabpanel'), 1); }
            }],
            listeners: {
                afterrender: me.updateSteps,
                tabchange: me.updateSteps,
                scope: me
            },
            defaults: {
                border: false,
                defaultType: 'textfield',
                layout: 'anchor',
                bodyPadding: 5,
                defaults: {
                    labelWidth: 150,
                    plugins: 'markallowblank',
                    allowBlank: false,
                    anchor: '100%',
                    labelAlign: 'right'
                }
            },
            items: [{
                title: t('General'),
                items: [{
                    xtype: App.user.isClient ? 'textfield' : 'userlookup',
                    name: 'id_user',
                    fieldLabel: t('Username'),
                    ownerForm: me,
                    allowBlank: App.user.isClient,
                    hidden: App.user.isClient
                }, {
                    xtype: 'plancombo',
                    name: 'id_plan',
                    fieldLabel: t('Plan'),
                    hidden: App.user.isClient,
                    allowBlank: App.user.isClient
                }, {
                    name: 'name',
                    fieldLabel: t('Name')
                }, {
                    xtype: 'siplookup', name: 'voice_sip_id', displayField: 'voice_sip_name',
                    fieldLabel: 'Outbound SIP account', ownerForm: me, allowBlank: false
                }, {
                    name: 'callerid',
                    fieldLabel: t('CallerID'),
                    allowBlank: true
                }, {
                    xtype: 'booleancombo',
                    name: 'status',
                    fieldLabel: t('Status')
                }, {
                    xtype: 'combo', name: 'voice_mode', fieldLabel: 'Voice schedule',
                    editable: false, queryMode: 'local', forceSelection: true, value: 'manual',
                    store: [['manual','Manual'],['always','Always'],['scheduled','Scheduled']],
                    listeners: {
                        change: function (field, value) {
                            var type = me.down('[name=type]'),
                                voice = !type || type.getValue() == null || Number(type.getValue()) === 1;
                            value = voice ? value : 'scheduled';
                            field.setVisible(voice);
                            var origin = me.down('[name=voice_sip_id]'),
                                plan = me.down('[name=id_plan]'),
                                caller = me.down('[name=callerid]');
                            if (origin && plan && caller) {
                                origin.setVisible(voice);
                                origin.allowBlank = !voice;
                                caller.setEmptyText(voice ? 'Blank uses SIP Caller ID' : '');
                                plan.setVisible(!voice && !App.user.isClient);
                                plan.allowBlank = voice || App.user.isClient;
                            }
                            Ext.Array.each(['voice_retries','voice_interval','voice_budget','voice_audio_key'], function (key) {
                                var item = me.down('[name=' + key + ']');
                                if (item) { item.setVisible(voice); }
                            });
                            var auto = me.down('[name=auto_reprocess]');
                            if (auto) { auto.setVisible(!voice); auto.allowBlank = voice; }
                            Ext.Array.each(['startingdate','expirationdate','daily_start_time','daily_stop_time',
                                'monday','tuesday','wednesday','thursday','friday','saturday','sunday'], function (key) {
                                var input = me.down('[name=' + key + ']');
                                if (input) {
                                    input.setVisible(value === 'scheduled');
                                    input.allowBlank = value !== 'scheduled';
                                }
                            });
                        },
                        afterrender: function (field) { field.fireEvent('change', field, field.getValue()); }
                    }
                }, {
                    xtype: 'numberfield', name: 'voice_budget', fieldLabel: 'Pause after spend (0 = off)',
                    value: 0, allowDecimals: true, maxLength: 19, decimalPrecision: 6, decimalSeparator: '.', minValue: 0, maxValue: 999999999999,
                    allowExponential: false, allowBlank: false
                }, {
                    xtype: 'numberfield', name: 'voice_retries', fieldLabel: 'Max retries',
                    value: 0, minValue: 0, maxValue: 5, allowDecimals: false
                }, {
                    xtype: 'numberfield', name: 'voice_interval', fieldLabel: 'Retry after (min)',
                    value: 15, minValue: 1, maxValue: 1440, allowDecimals: false
                }, {
                    xtype: 'datetimefield',
                    name: 'startingdate',
                    fieldLabel: t('Starting date'),
                    format: 'Y-m-d H:i:s',
                    value: new Date()
                }, {
                    xtype: 'datetimefield',
                    name: 'expirationdate',
                    fieldLabel: t('Expiration date'),
                    format: 'Y-m-d H:i:s',
                    value: '2030-01-01 00:00:00'
                }, {
                    xtype: 'campaigntypefullcombo',
                    name: 'type',
                    listeners: {
                        change: function () {
                            var mode = me.down('[name=voice_mode]');
                            if (mode) { mode.fireEvent('change', mode, mode.getValue()); }
                        }
                    },
                    fieldLabel: t('Type')
                }, {
                    xtype: 'uploadfield',
                    name: 'audio',
                    fieldLabel: t('Audio'),
                    emptyText: 'Select an wav or gsm File',
                    allowBlank: true,
                    extAllowed: ['wav', 'gsm']
                }, {
                    xtype: 'uploadfield',
                    name: 'audio_2',
                    fieldLabel: t('Audio 2'),
                    emptyText: 'Select an wav or gsm File',
                    allowBlank: true,
                    extAllowed: ['wav', 'gsm']
                }, {
                    xtype: 'textfield', name: 'voice_audio_key', fieldLabel: 'Key for Audio 2',
                    emptyText: 'Blank for standard playback', allowBlank: true,
                    maxLength: 1, enforceMaxLength: true, regex: /^[0-9]$/,
                    afterSubTpl: '<small>Enter 0–9 to play Audio 2 only on that key. The next key controls forwarding.</small>'
                }, {
                    xtype: 'yesnocombo',
                    name: 'restrict_phone',
                    fieldLabel: t('Restrict phone'),
                    hidden: App.user.isClient,
                    allowBlank: true
                }, {
                    xtype: 'noyescombo',
                    name: 'auto_reprocess',
                    fieldLabel: t('Auto reprocess')
                }, {
                    xtype: 'fieldset',
                    style: 'margin-top:10px; overflow: visible;',
                    title: t('Select one or more phonebook'),
                    collapsible: true,
                    collapsed: false,
                    height: 80,
                    items: [{
                        xtype: 'phonebooktag',
                        name: 'id_phonebook',
                        emptyText: 'Search and select contact lists',
                        filterPickList: true,
                        fieldLabel: t(''),
                        labelWidth: 10,
                        anchor: '100%',
                        allowBlank: true
                    }]
                }]
            }, {
                title: t('Forward'),
                items: [{
                    xtype: 'fieldset',
                    style: 'margin-top:10px; overflow: visible;',
                    title: t('Forward to'),
                    collapsible: true,
                    collapsed: false,
                    height: window.isThemeTriton ? 280 : 200,
                    defaults: {
                        labelWidth: 190,
                        anchor: '100%',
                        labelAlign: me.labelAlignFields
                    },
                    items: [{
                        xtype: 'combobox',
                        name: 'digit_authorize',
                        fieldLabel: t('Number to forward'),
                        forceSelection: true,
                        editable: false,
                        value: '-1',
                        store: [
                            ['-1', t('Disable')],
                            ['-2', t('Any digit')],
                            ['-3', t('Every')],
                            ['0', '0'],
                            ['1', '1'],
                            ['2', '2'],
                            ['3', '3'],
                            ['4', '4'],
                            ['5', '5'],
                            ['6', '6'],
                            ['7', '7'],
                            ['8', '8'],
                            ['9', '9']
                        ]
                    }, {
                        xtype: 'typecampaigndestinationcombo',
                        name: 'type_0',
                        fieldLabel: t('Forward type'),
                        allowBlank: true
                    }, {
                        xtype: 'ivrlookup',
                        ownerForm: me,
                        name: 'id_ivr_0',
                        fieldLabel: t('IVR'),
                        displayField: 'id_ivr_0_name',
                        allowBlank: true,
                        hidden: true
                    }, {
                        xtype: 'queuelookup',
                        ownerForm: me,
                        name: 'id_queue_0',
                        fieldLabel: t('Queue'),
                        displayField: 'id_queue_0_name',
                        allowBlank: true,
                        hidden: true
                    }, {
                        xtype: 'siplookup',
                        ownerForm: me,
                        name: 'id_sip_0',
                        fieldLabel: t('Sip user'),
                        displayField: 'id_sip_0_name',
                        allowBlank: true,
                        hidden: true
                    }, {
                        xtype: 'textfield',
                        name: 'extension_0',
                        fieldLabel: t('Destination'),
                        hidden: true
                    }, {
                        xtype: 'noyescombo',
                        name: 'record_call',
                        fieldLabel: t('Record call'),
                        allowBlank: true
                    }]
                }]
            }, {
                title: t('Schedules'),
                items: [{
                    name: 'daily_start_time',
                    fieldLabel: t('Daily start time'),
                    value: '09:00'
                }, {
                    name: 'daily_stop_time',
                    fieldLabel: t('Daily stop time'),
                    value: '18:00'
                }, {
                    xtype: 'yesnocombo',
                    name: 'monday',
                    fieldLabel: t('Monday')
                }, {
                    xtype: 'yesnocombo',
                    name: 'tuesday',
                    fieldLabel: t('Tuesday')
                }, {
                    xtype: 'yesnocombo',
                    name: 'wednesday',
                    fieldLabel: t('Wednesday')
                }, {
                    xtype: 'yesnocombo',
                    name: 'thursday',
                    fieldLabel: t('Thursday')
                }, {
                    xtype: 'yesnocombo',
                    name: 'friday',
                    fieldLabel: t('Friday')
                }, {
                    xtype: 'noyescombo',
                    name: 'saturday',
                    fieldLabel: t('Saturday')
                }, {
                    xtype: 'noyescombo',
                    name: 'sunday',
                    fieldLabel: t('Sunday')
                }]
            }, {
                title: t('Limit'),
                defaults: {
                    anchor: '0',
                    enableKeyEvents: true,
                    labelWidth: 250,
                    msgTarget: 'side',
                    plugins: 'markallowblank',
                    allowBlank: false
                },
                items: [{
                    name: 'frequency',
                    fieldLabel: t('Call limit'),
                    minValue: 1,
                    value: App.user.isClient ? App.user.campaign_user_limit : 10
                }, {
                    name: 'max_frequency',
                    fieldLabel: t('Maximum call limit'),
                    hidden: !App.user.isAdmin,
                    minValue: 1,
                    value: App.user.isClient ? App.user.campaign_user_limit : 10
                }, {
                    name: 'nb_callmade',
                    fieldLabel: t('Audio duration'),
                    hidden: !App.user.isAdmin,
                    allowBlank: true,
                    value: 0
                }, {
                    xtype: 'booleancombo',
                    name: 'enable_max_call',
                    fieldLabel: t('Toggle max completed calls'),
                    hidden: !App.user.isAdmin,
                    allowBlank: true,
                    value: 0
                }, {
                    name: 'secondusedreal',
                    fieldLabel: t('Max completed calls'),
                    hidden: !App.user.isAdmin,
                    allowBlank: true,
                    value: 0
                }]
            }, {
                title: t('Messages'),
                items: [{
                    name: 'from',
                    fieldLabel: 'From',
                    allowBlank: true
                }, {
                    name: 'whatsapp_template_name',
                    fieldLabel: t('WhatsApp template name'),
                    value: 'hello_world',
                    allowBlank: true
                }, {
                    name: 'whatsapp_template_language',
                    fieldLabel: t('WhatsApp template language'),
                    value: 'en_US',
                    allowBlank: true
                }, {
                    xtype: 'textareafield',
                    name: 'description',
                    fieldLabel: t('Message text'),
                    allowBlank: true,
                    maxLength: 300,
                    listeners: {
                        'change': function (field) {
                            text = field.getFieldLabel().split('(');
                            field.setFieldLabel(text[0] + ' (<font color=blue>' + field.getValue().length + '</font>)');
                        }
                    }
                }]
            }, {
                title: 'TTS',
                items: [{
                    xtype: 'component', padding: 10,
                    html: 'Text replaces the corresponding recording. Use %name% for the contact name. Enter 3–200 characters per prompt.'
                }, {
                    xtype: 'textareafield', grow: true, minLength: 3,
                    name: 'tts_audio',
                    fieldLabel: t('Audio 1 TTS'),
                    allowBlank: true,
                    maxLength: 200
                }, {
                    xtype: 'textareafield', grow: true, minLength: 3,
                    name: 'tts_audio2',
                    fieldLabel: t('Audio 2 TTS'),
                    allowBlank: true,
                    maxLength: 200
                }]
            }]
        }];
        me.callParent(arguments);
    },
    campaignSteps: function (panel) {
        return panel.items.items.filter(function (card) {
            return card.tab && !card.tab.hidden && !card.tab.disabled && !card.disabled;
        });
    },
    updateSteps: function (panel) {
        if (!panel.rendered) return;
        var steps = this.campaignSteps(panel), index = steps.indexOf(panel.getActiveTab());
        panel.down('#stepBack').setDisabled(index <= 0);
        panel.down('#stepNext').setDisabled(index < 0 || index >= steps.length - 1);
        panel.down('#stepLabel').setText(index < 0 ? '' : (index + 1) + ' / ' + steps.length);
    },
    moveStep: function (panel, direction) {
        var steps = this.campaignSteps(panel), active = panel.getActiveTab(),
            index = steps.indexOf(active), target = steps[index + direction];
        if (index < 0 || !target) return;
        if (direction > 0) {
            var invalid = active.query('[isFormField]').filter(function (field) {
                return field.isVisible(true) && !field.disabled && !field.isValid();
            });
            if (invalid.length) {
                invalid[0].focus();
                return;
            }
        }
        panel.setActiveTab(target);
    }
});