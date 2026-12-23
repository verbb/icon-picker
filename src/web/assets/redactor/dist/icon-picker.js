(function ($R) {
    $R.add('plugin', 'icon-picker', {
        init: function(app) {
            this.app = app;
            this.lang = app.lang;
            this.inline = app.inline;
            this.toolbar = app.toolbar;
            this.insertion = app.insertion;
            this.spriteNamespaces = {};

            // Redactor removes plain spans from a block that's changed to a heading, which would take the icon with them.
            // It keeps spans with this class. Adding it only for the change keeps it out of the saved content.
            var format = app.block.format;
            app.block.format = function() {
                var spans = Array.from(app.editor.getElement().get().querySelectorAll('.icon-picker-redactor-icon, .icon-picker-redactor-icon span')).filter(function(span) {
                    return !span.classList.contains('non-editable');
                });
                spans.forEach(function(span) { span.classList.add('non-editable'); });
                try {
                    return format.apply(this, arguments);
                } finally {
                    spans.forEach(function(span) { span.classList.remove('non-editable'); });
                }
            };

            // Icons are single objects in the editor, so that what's typed beside one doesn't go inside it. None of this is saved.
            app.cleaner.addConvertRules('icon-picker-icons', function($wrapper) {
                $wrapper.get().querySelectorAll('.icon-picker-redactor-icon').forEach(function(icon) {
                    // Text that was saved inside an icon has to stay editable
                    if (icon.textContent.trim().length > 2) return;
                    this.lockIcon(icon);
                    // Somewhere for the caret to go, which is after the link when the icon ends one
                    var last = !icon.nextSibling && icon.parentNode.tagName === 'A' ? icon.parentNode : icon;
                    if (icon.previousSibling?.nodeType !== 3) icon.before('\uFEFF');
                    if (last.nextSibling?.nodeType !== 3) last.after('\uFEFF');
                }.bind(this));
            }.bind(this));
            app.cleaner.addUnconvertRules('icon-picker-icons', function($wrapper) {
                var root = $wrapper.get();
                root.querySelectorAll('.icon-picker-redactor-icon').forEach(function(icon) { icon.removeAttribute('contenteditable'); });
                // Changing a link's text or clearing formats can leave the character behind without its icon
                if (!this.lockedIcons) return;
                var texts = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                while (texts.nextNode()) texts.currentNode.data = texts.currentNode.data.replace(/\u2060/g, '');
            }.bind(this));

            // Redactor ignores keys that would change a selection with a `non-editable` element. Icons only have the class so
            // they load correctly, so let selected text that includes one be deleted or typed over.
            app.selection.hasNonEditable = function() {
                if (this.isCollapsed()) return false;
                var template = document.createElement('template');
                template.innerHTML = this.getHtml();
                return !!template.content.querySelector('.non-editable:not(.icon-picker-redactor-icon)');
            };
            // The same goes for Backspace and Delete next to one
            $R.classes['input.delete'].prototype._isNonEditable = function(node) {
                return !!$R.dom(node).closest('.non-editable:not(.icon-picker-redactor-icon)').get();
            };

            // Setting a link's text replaces everything in the link, so leave text that hasn't changed or its icons are lost
            var link = $R.classes['link.component'].prototype;
            link.replaceText = link.replaceText || link._set_text;
            link._set_text = function(text) {
                var clean = function(value) { return value.replace(/[\uFEFF\u2060]/g, '').trim(); };
                if (!this.get().querySelector('.icon-picker-redactor-icon') || clean(text) !== clean(this.text())) this.replaceText(text);
            };
        },

        onstart: function() {
            // Protect existing inline images before Redactor converts ordinary images to figure blocks.
            var source = this.app.source;
            var html = source.getStartedContent();
            if (html.includes('icon-picker-redactor-icon')) {
                var template = document.createElement('template');
                template.innerHTML = html;
                var images = template.content.querySelectorAll('span.icon-picker-redactor-icon:not(.non-editable) > img');
                if (this.repairIcons(template.content) || images.length) {
                    images.forEach(function(image) { image.parentElement.classList.add('non-editable'); });
                    source.getElement().val(template.innerHTML);
                    source.rebuildStartedContent();
                }
            }
        },

        start: function() {
            this.stopped = false;
            this.app.cleaner.addConvertRules('icon-picker-sprites', function($wrapper) {
                // The field's first load is covered by `onstart()`. This is for content from the HTML view.
                this.repairIcons($wrapper.get());
                this.rewriteSprites($wrapper.get(), this.spriteNamespaces);
            }.bind(this));
            this.app.cleaner.addUnconvertRules('icon-picker-sprites', function($wrapper) {
                this.rewriteSprites($wrapper.get(), null);
            }.bind(this));
            this.button = this.toolbar.addButton('icon-picker', {
                title: Craft.t('icon-picker', 'Icon Picker'),
                api: 'plugin.icon-picker.open',
                icon: '<i class="verbb icon icon-picker"></i>',
            });

            // The picker closes on the Escape keydown, but Redactor closes its modal on the keyup that follows. Keep that
            // keyup from Redactor, so Escape only closes the picker and the chosen icon isn't lost.
            this.escapeKeyDown = function(event) {
                // A held Escape repeats after the first press has closed the picker, so keep the flag from the first press
                if (event.repeat) return;
                // Closed modals from other Redactor fields stay in the page, so use the one the key was pressed in. Its
                // Insert and Cancel buttons sit outside the picker's section, and the picker stays open when they have focus.
                var modal = event.target && event.target.closest ? event.target.closest('.redactor-modal') : null;
                this.pickerEscaped = event.key === 'Escape' && !!modal && Array.from(modal.querySelectorAll('#icon-picker-modal .ipui-icons-popover')).some(function(popover) {
                    return popover.open;
                });
            }.bind(this);
            this.escapeKeyUp = function(event) {
                if (event.key !== 'Escape') return;
                if (this.pickerEscaped) event.stopPropagation();
                this.pickerEscaped = false;
            }.bind(this);
            window.addEventListener('keydown', this.escapeKeyDown, true);
            window.addEventListener('keyup', this.escapeKeyUp, true);
        },

        onclick: function() {
            this.leaveIcon();
        },

        onkeyup: function() {
            if (window.getSelection().isCollapsed) this.leaveIcon();
        },

        onstarted: function() {
            this.loadSpritePreviews();
        },

        stop: function() {
            this.stopped = true;
            if (this.readyHandler) document.removeEventListener('icon-picker-ready', this.readyHandler);
            window.removeEventListener('keydown', this.escapeKeyDown, true);
            window.removeEventListener('keyup', this.escapeKeyUp, true);
        },

        // Clicking an icon or pressing End can leave the caret inside it, where typing does nothing, and a double click can
        // select what's inside it
        leaveIcon: function() {
            var selection = window.getSelection();
            if (!selection.rangeCount) return;
            var range = selection.getRangeAt(0).cloneRange();
            var find = function(node) { return (node.closest ? node : node.parentElement)?.closest('.redactor-in .icon-picker-redactor-icon[contenteditable="false"]'); };
            var start = find(range.startContainer);
            var end = find(range.endContainer);
            if (!start && !end) return;
            if (end) range.setEndAfter(end);
            if (start && !selection.isCollapsed) range.setStartBefore(start);
            else if (start) range.collapse(false);
            selection.removeAllRanges();
            selection.addRange(range);
        },

        lockIcon: function(icon) {
            this.lockedIcons = true;
            icon.setAttribute('contenteditable', 'false');
            if (!icon.textContent.includes('\u2060')) (icon.querySelector('span') || icon).append('\u2060');
        },

        repairIcons: function(root) {
            var changed = false;
            // Craft saves an icon's SVG over several lines, after an XML declaration that's read as a comment. In a table cell,
            // Redactor starts a new line of content at each line break, which takes the SVG apart.
            root.querySelectorAll('.icon-picker-redactor-icon').forEach(function(icon) {
                var walker = document.createTreeWalker(icon, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_COMMENT);
                var nodes = [];
                while (walker.nextNode()) nodes.push(walker.currentNode);
                nodes.forEach(function(node) {
                    if (node.nodeType === Node.TEXT_NODE && !/[\r\n]/.test(node.data)) return;
                    changed = true;
                    // Spaces show in an SVG's own text
                    if (node.nodeType === Node.COMMENT_NODE || (!node.data.trim() && !node.parentNode.closest('text'))) node.remove();
                    else node.data = node.data.replace(/\r\n?|\n/g, ' ');
                });
            });
            // Sprites that were already taken apart still name their symbol, so they can be put back.
            root.querySelectorAll('.icon-picker-redactor-icon svg[class*="ip-sprite-symbol-"]').forEach(function(svg) {
                if (svg.querySelector('use')) return;
                var symbol = Array.from(svg.classList).find(function(name) { return name.startsWith('ip-sprite-symbol-'); });
                try { symbol = decodeURIComponent(symbol.slice('ip-sprite-symbol-'.length)); } catch (error) { return; }
                svg.appendChild(document.createElementNS('http://www.w3.org/2000/svg', 'use')).setAttribute('href', '#' + symbol);
                changed = true;
            });
            return changed;
        },

        rewriteSprites: function(root, namespaces) {
            // Older rich text has no source marker. Resolve it only when one sheet matches.
            if (namespaces) {
                root.querySelectorAll('.icon-picker-redactor-icon svg:not([class*="ip-sprite-sheet-"])').forEach(function(svg) {
                    var use = svg.querySelector('use');
                    var href = use?.getAttribute('href') || use?.getAttribute('xlink:href');
                    if (!href?.startsWith('#')) return;
                    var symbol = href.slice(1);
                    var matches = Object.keys(namespaces).filter(function(sheet) {
                        return document.getElementById(namespaces[sheet] + '-' + symbol);
                    });
                    if (matches.length === 1) svg.classList.add('ip-sprite-sheet-' + encodeURIComponent(matches[0]), 'ip-sprite-symbol-' + encodeURIComponent(symbol));
                });
            }
            root.querySelectorAll('svg[class*="ip-sprite-sheet-"]').forEach(function(svg) {
                var classes = Array.from(svg.classList);
                var sheet = classes.find(function(name) { return name.startsWith('ip-sprite-sheet-'); });
                var symbol = classes.find(function(name) { return name.startsWith('ip-sprite-symbol-'); });
                if (!sheet || !symbol) return;
                try {
                    sheet = decodeURIComponent(sheet.slice('ip-sprite-sheet-'.length));
                    symbol = decodeURIComponent(symbol.slice('ip-sprite-symbol-'.length));
                } catch (error) { return; }
                var use = svg.querySelector('use');
                if (!use || (namespaces && !namespaces[sheet])) return;
                use.removeAttributeNS('http://www.w3.org/1999/xlink', 'href');
                use.removeAttribute('xlink:href');
                use.setAttribute('href', '#' + (namespaces ? namespaces[sheet] + '-' : '') + symbol);
            });
        },

        loadSpritePreviews: function() {
            var root = this.app.editor.getElement().get();
            // Icons drawn with an `img` have nothing to load
            if (!root.querySelector('.icon-picker-redactor-icon svg use, .icon-picker-redactor-icon span')) return;
            var load = function() {
                if (this.stopped) return;
                Craft.IconPicker.loadRedactorSpriteSheets().then(function(namespaces) {
                    if (this.stopped) return;
                    this.spriteNamespaces = namespaces;
                    this.rewriteSprites(root, namespaces);
                }.bind(this)).catch(function(error) {
                    console.error('[icon-picker] Failed to load Redactor sprite previews', error);
                });
            }.bind(this);
            if (Craft.IconPicker?.loadRedactorSpriteSheets) {
                load();
            } else {
                this.readyHandler = load;
                document.addEventListener('icon-picker-ready', load, { once: true });
            }
        },

        modals: {
            iconPickerModal: '<section id="icon-picker-modal"><div class="modal-content"><span class="spinner big main-spinner"></span></div></section>',
        },

        open: function() {
            var options = {
                title: 'Icon Picker',
                name: 'iconPickerModal',
                width: '650px',
                height: '80px',
                handle: 'insert',
                commands: {
                    insert: { title: 'Insert' },
                    cancel: { title: 'Cancel' },
                }
            };

            this.app.api('module.modal.build', options);
        },

        onmodal: {
            iconPickerModal: {
                opened: function($modal, $form) {
                    var $container = $modal.$modalBody.find('.modal-content');
                    var $spinner = $modal.$modalBody.find('.main-spinner');

                    Craft.sendActionRequest('POST', 'icon-picker/redactor')
                        .then(function(response) {
                            $spinner.addClass('hidden');
                            $container.html(response.data.inputHtml);
                            Garnish.$bod.append(response.data.footHtml);
                        })
                        .catch(function(error) {
                            $spinner.addClass('hidden');
                            $container.text(error.response?.data?.message || Craft.t('icon-picker', 'Request failed.'));
                            console.error(error);
                        });
                },

                insert: function($modal, $form) {
                    // Solo SVGs will be in a div, while others won't
                    var $icon = $modal.$modalBody.find('.ipui-icon-input-item .ipui-icon-input-svg');

                    if ($icon.find('div').length) {
                        $icon = $icon.find('div');
                    }

                    var iconHtml = $icon.html();

                    if (!iconHtml) {
                        return;
                    }

                    // Replace any xmlns attributes which don't place nice in Redactor
                    iconHtml = iconHtml.replace(/xmlns=\"(.*?)\"/g, '');

                    this.app.api('module.modal.close');
                    this.app.selection.restore();

                    var node = $('<span class="icon-picker-redactor-icon" />').html(iconHtml, false);
                    if (node.find('img').length) {
                        node.addClass('non-editable');
                    }
                    // Redactor adds this to spans when it loads a field, and removes it when saving. Without it, pressing Backspace
                    // or Delete anywhere in the field removes the spans in headings, and the icon with them.
                    var wrapper = node.get(0);
                    [wrapper].concat(Array.from(wrapper.querySelectorAll('span'))).forEach(function(span) {
                        span.setAttribute('data-redactor-span', 'true');
                    });
                    // Redactor inserts a copy of the node
                    this.lockIcon(this.app.insertion.insertNode(node)[0]);
                    // Serialize public symbol IDs before an immediately following form save.
                    this.app.broadcast('hardsync');
                    this.loadSpritePreviews();
                },
            },
        },
    });
})(Redactor);
