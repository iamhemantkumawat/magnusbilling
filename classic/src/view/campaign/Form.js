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
                            var panel = field.up('tabpanel');
                            if (panel && panel.rendered) me.updateSteps(panel);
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
                            Ext.Array.each(['voice_concurrency','voice_retries','voice_interval','voice_budget','voice_audio_key'], function (key) {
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
                    xtype: 'numberfield', name: 'voice_budget',
                    afterSubTpl: '<small>Pauses new calls when posted costs reach this amount. Calls in progress can add charges.</small>', fieldLabel: 'Pause at run cost (0 = off)',
                    value: 0, allowDecimals: true, maxLength: 19, decimalPrecision: 6, decimalSeparator: '.', minValue: 0, maxValue: 999999999999,
                    allowExponential: false, allowBlank: false
                }, {
                    xtype: 'numberfield', name: 'voice_retries', fieldLabel: 'Max retries',
                    value: 0, minValue: 0, maxValue: 5, allowDecimals: false
                }, {
                    xtype: 'numberfield', name: 'voice_interval', fieldLabel: 'Retry after (min)',
                    value: 3, minValue: 1, maxValue: 1440, allowDecimals: false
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
                    maxLength: 1, enforceMaxLength: true, regex: /^[0-9]?$/,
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
                    xtype: 'numberfield', name: 'voice_concurrency',
                    fieldLabel: 'Simultaneous calls', minValue: 1, maxValue: 65535, value: 1,
                    allowDecimals: false, allowExponential: false,
                    afterSubTpl: '<small>Includes ringing and connected calls. The user limit is shared across campaigns.</small>',
                    listeners: {afterrender: function (field) {
                        if (!App.user.isClient) return;
                        Ext.Ajax.request({url: 'index.php/campaign/concurrencyLimit', method: 'POST',
                            success: function (response) {
                                var data = Ext.decode(response.responseText, true);
                                if (!field.destroyed && data && Number(data.limit) > 0) {
                                    field.setMaxValue(Number(data.limit));
                                    field.setFieldLabel('Simultaneous calls (max ' + Number(data.limit) + ')');
                                }
                            }});
                    }}
                }, {
                    name: 'frequency',
                    fieldLabel: 'Dials per minute',
                    minValue: 1,
                    value: App.user.isClient ? App.user.campaign_user_limit : 10
                }, {
                    name: 'max_frequency',
                    fieldLabel: 'Max dials per minute',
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
                    html: 'gTTS sends text to Google. Text replaces the corresponding recording. Use %name% for the contact name. Enter 3–200 characters per prompt.'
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
        var steps = me.items[0].items;
        steps.push({
            title: 'Audio & IVR', scrollable: true, bodyPadding: 14,
            items: [
                {xtype: 'hiddenfield', name: 'voice_flow', allowBlank: true,
                    listeners: {change: function (field, value) {
                        var tab = me.down('#campaignForward'), routes = Ext.decode(value || '{}', true);
                        var standard = !routes || !Object.keys(routes).length;
                        if (tab && tab.tab) tab.tab.setVisible(standard);
                        Ext.Array.each(['[name=voice_audio_key]', '[name=tts_audio2]', '#previewSecondSpeech'], function (key) {
                            var control = me.down(key);
                            if (control) control.setVisible(standard);
                        });
                    }}},
                {xtype: 'component', html: '<h3>Audio library and call menu</h3>Reuse a campaign recording or route keypresses to a SIP account, queue or DID IVR. Linked recordings follow changes to the source campaign. A menu replaces the standard second prompt, polls and forwarding.'},
                {xtype: 'button', margin: '12 0', text: 'Advanced IVR / reuse recording (optional)', handler: function () { me.voiceOptions(false); }},
                {xtype: 'component', itemId: 'routePreview'}
            ]
        }, {
            title: 'Review', itemId: 'voiceReview', bodyPadding: 16, scrollable: true,
            items: [{xtype: 'component', itemId: 'summary'}]
        });
        // Keep the original field instances and native save/upload path.
        var general = steps[0], forward = steps[1], schedule = steps[2], limits = steps[3],
            messages = steps[4], speech = steps[5], menu = steps[6], review = steps[7],
            contacts = {title: 'Contacts', items: []}, prompts = {title: 'Prompts', items: []};
        general.items = general.items.filter(function (item) {
            if (item.xtype === 'fieldset' || item.name === 'restrict_phone') {
                contacts.items.push(item);
            } else if (['audio','audio_2','voice_audio_key'].indexOf(item.name) >= 0) {
                prompts.items.push(item);
            } else {
                return true;
            }
            return false;
        });
        ['tts_audio2','tts_audio'].forEach(function (name, index) {
            speech.items.splice(index ? 2 : 3, 0, {
                xtype: 'button', itemId: index ? 'previewFirstSpeech' : 'previewSecondSpeech', text: index ? '▶ Play Audio 1 TTS' : '▶ Play Audio 2 TTS',
                handler: function () { me.previewSpeech(me.getForm().findField(name).getValue(), '', me.getForm().findField('voice_preset').getValue()); }
            });
        });
        speech.items.splice(1,0,{xtype: 'combo', name: 'voice_preset', fieldLabel: 'gTTS voice',
            store: me.speechPresets(), queryMode: 'local', editable: false, allowBlank: true,
            emptyText: 'Use system voice', value: '', displayField: 'field2', valueField: 'field1'});
        prompts.items = prompts.items.concat(speech.items);
        contacts.items.unshift({xtype: 'component', margin: '0 0 12',
            html: 'Select one or more contact lists. Voice calls require recorded consent. Duplicate numbers are combined for each run.'});
        menu.items = prompts.items.concat(menu.items);
        menu.title = 'Audio & IVR';
        forward.itemId = 'campaignForward';
        forward.items.unshift({xtype: 'component', margin: '0 0 12', html: 'Standard forwarding applies only when the IVR builder has no routes.'});
        schedule.itemId = 'campaignSchedule';
        messages.itemId = 'campaignMessages';
        me.items[0].deferredRender = false;
        me.items[0].items = [general, contacts, menu, forward, schedule, limits, messages, review];
        Ext.Array.each(steps, function (step) { step.scrollable = true; });
        me.callParent(arguments);
    },
    speechPresets: function () {
        var presets = [['','Use system voice']];
        Ext.Object.each({'en-US':'English (US)','en-GB':'English (UK)','en-IN':'English (India)','en-AU':'English (Australia)',
            'hi-IN':'Hindi (India)','it-IT':'Italian','es-ES':'Spanish (Spain)','de-DE':'German',
            'pt-BR':'Portuguese (Brazil)','pt-PT':'Portuguese (Portugal)','tr-TR':'Turkish'}, function (code, label) {
            presets.push([code,label]);
        });
        return presets;
    },
    previewSpeech: function (text, engine, preset, ivr) {
        if (!text || !text.trim()) return Ext.Msg.alert('Speech', 'Enter a message to preview.');
        if (engine && engine !== 'local' && engine !== 'gtts') return Ext.Msg.alert('Speech', 'Select gTTS or local speech for preview.');
        Ext.Ajax.request({
            url: ivr ? 'index.php/ivr/previewSpeech' : 'index.php/campaign/previewSpeech', method: 'POST',
            params: {text: text, engine: engine || '', preset: preset || ''},
            callback: function (options, ok, response) {
                var data = ok && Ext.decode(response.responseText, true);
                if (!data || !data.audio) return Ext.Msg.alert('Speech', 'Preview unavailable. Check the speech engine in Configuration and try again.');
                var player = document.createElement('audio');
                player.controls = true;
                player.src = 'data:audio/wav;base64,' + data.audio;
                Ext.create('Ext.window.Window', {
                    title: 'Speech preview', modal: true, bodyPadding: 12, width: 340,
                    listeners: {
                        show: function (dialog) {
                            dialog.body.dom.appendChild(player);
                            dialog.updateLayout();
                            player.play().catch(Ext.emptyFn);
                        },
                        destroy: function () { player.pause(); }
                    }
                }).show();
            }
        });
    },
    voiceOptions: function (speech) {
        var me = this, form = speech ? null : me.getForm(), record = form && form.getRecord(),
            owner = form ? form.findField('id_user').getValue() : 0;
        Ext.Ajax.request({
            url: 'index.php/campaign/voiceOptions', method: 'POST',
            params: {owner: owner, campaign: record ? record.get('id') : 0},
            callback: function (options, ok, response) {
                var data = ok && Ext.decode(response.responseText, true);
                if (me.destroyed) return;
                if (!data || !data.success) return Ext.Msg.alert('Campaign', 'Could not load account options.');
                if (!speech) return me.menuEditor(data.options);
                if (!data.root) return Ext.Msg.alert('Speech', 'Only root can change these settings.');
                var cfg = data.tts || {}, win = Ext.create('Ext.window.Window', {
                    title: 'Campaign speech settings', modal: true, width: 440, layout: 'fit',
                    items: [{xtype: 'form', bodyPadding: 16, defaults: {anchor: '100%', labelWidth: 100},
                        items: [
                            {xtype: 'component', html: 'gTTS sends text to Google. Accents depend on availability. Voice ID and Model ID apply to ElevenLabs only.', margin: '0 0 14'},
                            {xtype: 'combo', name: 'engine', fieldLabel: 'Engine', editable: false, queryMode: 'local',
                                store: [['default','System default'],['gtts','Google Translate (gTTS)'],['local','Free local speech (English)'],['elevenlabs','ElevenLabs']], value: cfg.engine || 'default'},
                            {xtype: 'combo', name: 'preset', fieldLabel: 'gTTS default', queryMode: 'local', editable: false,
                                store: me.speechPresets().slice(1), value: cfg.engine === 'gtts' ? cfg.voice : 'en-US'},
                            {xtype: 'textfield', name: 'sample', fieldLabel: 'Test text', submitValue: false, maxLength: 200, value: 'Welcome. This is a sample voice message.'},
                            {xtype: 'textfield', name: 'voice', fieldLabel: 'Voice ID', value: cfg.engine === 'gtts' ? '' : cfg.voice || '', minLength: 10, maxLength: 40},
                            {xtype: 'textfield', name: 'model', fieldLabel: 'Model ID', value: cfg.model || '', minLength: 3, maxLength: 40}
                        ]
                    }],
                    buttons: [{text: 'Play sample', handler: function () {
                        me.previewSpeech(win.down('[name=sample]').getValue(), win.down('[name=engine]').getValue(), win.down('[name=preset]').getValue());
                    }}, {text: 'Save speech settings', handler: function () {
                        var settings = win.down('form').getForm();
                        if (!settings.isValid()) return;
                        Ext.Ajax.request({url: 'index.php/campaign/voiceTts', method: 'POST', params: settings.getValues(),
                            callback: function (o, success, r) {
                                var result = success && Ext.decode(r.responseText, true);
                                if (result && result.success) win.close();
                                else Ext.Msg.alert('Speech', 'Settings could not be saved. Check the IDs and root access.');
                            }});
                    }}]
                });
                win.show();
            }
        });
    },
    menuEditor: function (options) {
        var me = this, field = me.getForm().findField('voice_flow'),
            flow = Ext.decode(field.getValue() || '{}', true) || {},
            actions = [['play','Play recording'],['pjsip','SIP account'],['queue','Queue'],['ivr','DID IVR'],['end','End call']],
            win, path, kind, target, grid;
        function refresh() {
            var rows = Object.keys(flow).sort().map(function (key) {
                var parts = flow[key].split(':'), type = parts.shift(), value = parts.join(':'),
                    match = Ext.Array.findBy(options[type] || [], function (row) { return row[0] === value; });
                return {key: key, digits: key.slice(1) || 'Greeting', action: actions.filter(function (a) { return a[0] === type; })[0][1],
                    label: type === 'end' ? '' : match ? match[1] : 'Unavailable'};
            });
            grid.getStore().loadData(rows);
        }
        function setTargets(type) {
            target.clearValue();
            target.setDisabled(type === 'end');
            target.getStore().loadData((options[type] || []).map(function (row) { return {id: row[0], name: row[1]}; }));
        }
        function change(remove) {
            var key = 'p' + path.getValue(), type = kind.getValue(), id = target.getValue();
            if (!path.isValid()) return;
            if (!remove) {
                if (key === 'p' && type !== 'play') return Ext.Msg.alert('Greeting', 'Select Play recording for the greeting.');
                if (key.length > 2 && (flow[key.slice(0,-1)] || '').indexOf('play:') !== 0)
                    return Ext.Msg.alert('Menu', 'Add a recording for the parent key path first.');
                if (type !== 'end' && !id) return Ext.Msg.alert('Menu', 'Choose an available destination.');
                if (!flow[key] && Object.keys(flow).length >= 100) return Ext.Msg.alert('Menu', 'Maximum 100 routes.');
            }
            if (key !== 'p' && (remove || type !== 'play') && Object.keys(flow).some(function (k) { return k !== key && k.indexOf(key) === 0; }))
                return Ext.Msg.alert('Menu', 'Remove the child routes first.');
            if (remove) delete flow[key];
            else flow[key] = type === 'end' ? type : type + ':' + id;
            refresh();
        }
        win = Ext.create('Ext.window.Window', {
            title: 'Audio library and IVR builder', modal: true, layout: 'anchor', bodyPadding: 14,
            width: Math.min(640, Ext.Element.getViewportWidth()), maxHeight: Ext.Element.getViewportHeight(), scrollable: true,
            defaults: {anchor: '100%', labelWidth: 105},
            items: [
                {xtype: 'component', margin: '0 0 12', html: 'Leave the path blank for a library greeting. Otherwise Audio 1 plays first. Example: add a recording at 1, then a queue at 12 for callers who press 1 then 2. Unmapped keys and timeouts end the call.'},
                {xtype: 'textfield', itemId: 'digits', fieldLabel: 'Key path', emptyText: 'Greeting', regex: /^[0-9]{0,8}$/},
                {xtype: 'combo', itemId: 'kind', loadStore: Ext.emptyFn, fieldLabel: 'Action', store: actions, value: 'play', queryMode: 'local', editable: false,
                    listeners: {select: function (box) { setTargets(box.getValue()); }}},
                {xtype: 'combo', itemId: 'target', loadStore: Ext.emptyFn, fieldLabel: 'Destination', displayField: 'name', valueField: 'id',
                    store: {fields: ['id','name'], data: []}, queryMode: 'local', forceSelection: true, minChars: 0,
                    emptyText: 'Search this account', listConfig: {getInnerTpl: function () { return '{name:htmlEncode}'; }}},
                {xtype: 'toolbar', items: [{text: 'Add / replace', handler: function () { change(false); }},
                    {text: 'Remove path', handler: function () { change(true); }}]},
                {xtype: 'grid', height: 190, store: {fields: ['key','digits','action','label'], data: []},
                    columns: [{text: 'Path', dataIndex: 'digits'}, {text: 'Action', dataIndex: 'action', width: 145},
                        {text: 'Destination', dataIndex: 'label', flex: 1, renderer: Ext.String.htmlEncode}],
                    listeners: {itemclick: function (view, row) {
                        var key = row.get('key'), parts = flow[key].split(':');
                        path.setValue(key.slice(1)); kind.setValue(parts.shift()); setTargets(kind.getValue()); target.setValue(parts.join(':') || null);
                    }}}
            ],
            buttons: [{text: 'Cancel', handler: function () { win.close(); }}, {text: 'Apply to campaign', handler: function () {
                field.setValue(Object.keys(flow).length ? Ext.encode(flow) : '');
                me.refreshReview();
                win.close();
            }}]
        });
        path = win.down('#digits'); kind = win.down('#kind'); target = win.down('#target'); grid = win.down('grid');
        win.show(); setTargets('play'); refresh();
    },
    refreshReview: function () {
        var me = this, form = me.getForm(), encode = Ext.String.htmlEncode,
            flow = Ext.decode(form.findField('voice_flow').getValue() || '{}', true) || {},
            menu = Object.keys(flow).sort().map(function (key) {
                return '<p>' + encode(key.slice(1) || 'Greeting') + ' → ' + encode(flow[key]) + '</p>';
            }).join('') || '<p>Standard playback and forwarding</p>';
        if (Object.keys(flow).length) menu = '<p><b>IVR active</b> · Standard forwarding, polls and automatic Audio 2 playback are skipped.</p>' + menu;
        me.down('#routePreview').update(menu);
        var summary = ['name','id_phonebook','voice_sip_id','callerid','voice_mode','startingdate','expirationdate','daily_start_time','daily_stop_time','voice_budget','voice_retries','voice_interval','voice_concurrency','frequency','audio','audio_2','voice_audio_key','tts_audio','tts_audio2','digit_authorize','type_0','id_sip_0','id_queue_0','id_ivr_0'].map(function (name) {
            var field = form.findField(name);
            if (Object.keys(flow).length && /^(audio_2|voice_audio_key|tts_audio2|digit_authorize|type_0|id_sip_0|id_queue_0|id_ivr_0)$/.test(name)) return '';
            if (!field || field.hidden || field.disabled) return '';
            var value = (field.getRawValue && field.getRawValue()) || field.getValue();
            if (name === 'id_phonebook' && field.getValueRecords) {
                value = field.getValueRecords().map(function (row) { return row.get(field.displayField); }).join(', ');
            }
            return '<p><b>' + encode(Ext.util.Format.stripTags(field.getFieldLabel() || 'Contact lists').trim()) + '</b> &nbsp; ' +
                encode(String(value == null || value === '' ? '—' : value)) + '</p>';
        }).join('');
        me.down('#summary').update('<h3>Review campaign</h3>' + summary + '<h3>Call menu</h3>' + menu +
            '<p>Save to apply changes. Start manual campaigns from Campaigns Dashboard.</p>');
    },
    syncWizard: function (panel, voice, mode) {
        var schedule = panel.down('#campaignSchedule'), messages = panel.down('#campaignMessages');
        if (schedule && schedule.tab) schedule.tab.setVisible(!voice || mode === 'scheduled');
        if (messages && messages.tab) messages.tab.setVisible(!voice);
    },
    campaignSteps: function (panel) {
        return panel.items.items.filter(function (card) {
            return card.tab && !card.tab.hidden && !card.tab.disabled && !card.disabled;
        });
    },
    updateSteps: function (panel) {
        if (!panel.rendered) return;
        var mode = panel.down('[name=voice_mode]'), type = panel.down('[name=type]');
        if (mode && type) this.syncWizard(panel, type.getValue() == null || Number(type.getValue()) === 1, mode.getValue());
        if (panel.getActiveTab() && (panel.getActiveTab().getItemId() === 'voiceReview' ||
            panel.getActiveTab().down('#routePreview'))) this.refreshReview();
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