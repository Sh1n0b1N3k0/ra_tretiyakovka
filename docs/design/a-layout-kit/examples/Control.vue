<template>
    <div
        class="a-control"
        :class="{
            'a-control--default': fixedView === 'default',
            'a-control--error': fixedView === 'error',
        }"
        :data-readonly="readonly"
        :data-disabled="disabled"
        @click="proxyEmit('click', $event)"
    >
        <span v-if="label" class="a-control__label">{{ label }}</span>
        <div :class="{[outerWrapperClass]: outerWrapperClass}">
            <label class="a-control__inner-wrapper">
                <AtomSvg
                    v-if="leftIcon"
                    class="a-control__icon"
                    :class="{
                        'a-control__icon--interactive': leftIconReallyInteractive,
                        [leftIconClass]: leftIconClass,
                    }"
                    :name="leftIcon"
                    @click="onLeftIconClick"
                />
                <slot/>
                <AtomSvg
                    v-if="rightIcon"
                    class="a-control__icon"
                    :class="{
                        'a-control__icon--interactive': rightIconReallyInteractive,
                        [rightIconClass]: rightIconClass,
                    }"
                    :name="rightIcon"
                    @click="onRightIconClick"
                />
            </label>
            <slot name="after-wrapper"/>
        </div>
        <span v-if="error" class="a-control__error">{{ error }}</span>
    </div>
</template>

<script>
import AtomSvg from '@/components/adict/atoms/Svg';

export default {
    name: 'Control',

    props: {
        outerWrapperClass: {
            type: String,
            default: null,
        },
        label: String,
        error: String,
        view: {
            type: String,
            default: 'default',
        },
        leftIcon: {
            type: String,
            default: null,
        },
        rightIcon: {
            type: String,
            default: null,
        },
        leftIconClass: {
            type: String,
            default: null,
        },
        rightIconClass: {
            type: String,
            default: null,
        },
        leftIconInteractive: {
            type: Boolean,
            default: false,
        },
        rightIconInteractive: {
            type: Boolean,
            default: false,
        },
        iconsInteractive: {
            type: Boolean,
            default: false,
        },
        readonly: {
            type: Boolean,
            default: false,
        },
        disabled: {
            type: Boolean,
            default: false,
        },
    },

    components: {
        AtomSvg,
    },

    computed: {
        fixedView() {
            if (this.error) {
                return 'error';
            }

            return this.view;
        },
        leftIconReallyInteractive() {
            return this.leftIconInteractive || this.iconsInteractive;
        },
        rightIconReallyInteractive() {
            return this.rightIconInteractive || this.iconsInteractive;
        },
    },

    methods: {
        onLeftIconClick(event) {
            if (!this.leftIconReallyInteractive) return;

            this.proxyEmit('leftIconClick', event);
        },
        onRightIconClick(event) {
            if (!this.rightIconReallyInteractive) return;

            this.proxyEmit('rightIconClick', event);
        },
    },
}
</script>
