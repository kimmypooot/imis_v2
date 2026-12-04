import { Node, mergeAttributes } from '@tiptap/vue-3';
import { CALLOUTS } from '../../Utils/announcementMarkup.js';

/** The same tones as the callout boxes on the portal (AnnouncementBlock). */
const tones = {
    info: 'border-info-border bg-info-bg/60 before:text-info-fg',
    warning: 'border-warning-border bg-warning-bg/60 before:text-warning-fg',
    danger: 'border-danger-border bg-danger-bg/60 before:text-danger-fg',
    success: 'border-success-border bg-success-bg/60 before:text-success-fg',
};

/**
 * The colored box that "Note:", "Important:", "Deadline:" … open in the
 * announcement language. Its label is drawn from the data attribute, so the
 * stored text is only ever the prefix.
 */
export const Callout = Node.create({
    name: 'callout',
    group: 'block',
    content: '(paragraph | bulletList | orderedList | blockquote)+',
    defining: true,

    addAttributes() {
        return {
            type: {
                default: 'note',
                parseHTML: (element) => element.getAttribute('data-callout') || 'note',
                renderHTML: (attributes) => ({ 'data-callout': attributes.type }),
            },
        };
    },

    parseHTML() {
        return [{ tag: 'div[data-callout]' }];
    },

    renderHTML({ node, HTMLAttributes }) {
        const callout = CALLOUTS[node.attrs.type] ?? CALLOUTS.note;

        return [
            'div',
            mergeAttributes(HTMLAttributes, {
                'data-label': callout.label,
                class: `space-y-2 rounded-lg border px-4 py-3 before:block before:text-xs before:font-semibold before:tracking-wide before:uppercase before:content-[attr(data-label)] ${tones[callout.tone]}`,
            }),
            0,
        ];
    },

    addCommands() {
        return {
            /** Puts the selection in a callout of this kind; again on the same kind takes it out; on another kind changes it. */
            toggleCallout:
                (type) =>
                ({ commands, editor }) => {
                    if (editor.isActive(this.name, { type })) {
                        return commands.lift(this.name);
                    }

                    return editor.isActive(this.name) ? commands.updateAttributes(this.name, { type }) : commands.wrapIn(this.name, { type });
                },
        };
    },
});
