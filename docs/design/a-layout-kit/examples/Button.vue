<template>
    <component
        class="a-button"
        :is="element"
        :class="{
            'a-button--accent': view === 'accent',
            'a-button--stroke': view === 'stroke',
            'a-button--stroke-accent': view === 'stroke-accent',
            'a-button--clear': view === 'clear',
            'a-button--icon-only': iconOnly,
            'a-button--big': size === 'big',
            'a-button--medium': size === 'medium',
            'a-button--align-left': align === 'left',
            'a-button--align-center': align === 'center',
            'a-button--align-right': align === 'right',
            'a-button--max-content': width === 'max-content',
            'a-button--min-content': width === 'min-content',
            'a-button--nowrap': nowrap,
        }"
        v-bind="$attrs"
        @click="$emit('click', $event)"
    >
        <AtomSvg
            v-if="leftIcon"
            class="a-button__icon"
            :class="{[leftIconClass]: leftIconClass}"
            :name="leftIcon"
        />
        <span v-if="label !== null" class="a-button__label">{{ label }}</span>
        <AtomSvg v-if="rightIcon" class="a-button__icon" :name="rightIcon"/>
    </component>
</template>

<script>
import AtomSvg from './Svg';

export default {
    name: 'Button',

    props: {
        label: {
            default: null,
        },
        element: {
            type: String,
            default: 'button',
        },
        view: {
            type: String,
            default: 'accent',
        },
        leftIcon: {
            type: String,
            default: null,
        },
        leftIconClass: {
            type: String,
            default: null,
        },
        rightIcon: {
            type: String,
            default: null,
        },
        iconOnly: {
            type: Boolean,
            default: false,
        },
        size: {
            type: String,
            default: 'big',
        },
        align: {
            type: String,
            default: 'center',
        },
        width: {
            type: String,
            default: null,
        },
        nowrap: {
            type: Boolean,
            default: false,
        },
    },

    components: {
        AtomSvg,
    },
}
</script>
