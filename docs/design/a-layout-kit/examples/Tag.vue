<template>
    <div
        class="a-tag"
        :class="{
            'a-tag--disabled': view === 'disabled',
            'a-tag--stroke-accent': view === 'stroke-accent',
            'a-tag--accent': view === 'accent',
            'a-tag--failure': view === 'failure',
            'a-tag--main-bg': view === 'main-bg',
            'a-tag--stroke-disabled': view === 'stroke-disabled',
            'a-tag--stroke-default': view === 'stroke-default',
            'a-tag--max-content': width === 'max-content',
            'a-tag--min-content': width === 'min-content',
            'a-tag--mini': size === 'mini',
        }"
    >
        <AtomSvg v-if="leftIcon" class="a-tag__icon" :name="leftIcon"/>
        <span class="a-tag__label">{{ label }}</span>
        <AtomSvg v-if="rightIcon" class="a-tag__icon" :name="rightIcon"/>
    </div>
</template>

<script>
import AtomSvg from "@/components/adict/atoms/Svg";

export default {
    name: 'Tag',

    components: {
        AtomSvg,
    },

    props: {
        label: [String, Number],
        view: {
            type: String,
            default: 'accent',
        },
        disabled: {
            type: Boolean,
            default: false,
        },
        leftIcon: {
            type: String,
            default: null,
        },
        rightIcon: {
            type: String,
            default: null,
        },
        width: {
            type: String,
            default: null,
        },
        size: {
          type: String,
          default: null
        }
    },
}
</script>
