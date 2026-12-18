<template>
    <Control class="a-input" v-bind="$attrs" @proxy="proxyEmit">
        <input
            v-if="!textarea"
            ref="inputRef"
            class="a-input__target"
            :placeholder="placeholderLocal"
            :value="value"
            @input="onInput($event)"
        />
        <textarea
            v-else
            ref="inputRef"
            class="a-input__target a-input__target--textarea"
            :placeholder="placeholderLocal"
            :rows="rows"
            :value="value"
            @input="onInput($event)"
        />
    </Control>
</template>

<script>
import Inputmask from 'inputmask';

import {inputMaskAliases} from '@/utils/inputMaskAliases';

import Control from '@/components/adict/atoms/Control';

export default {
    name: 'Input',

    props: {
        placeholder: {
            type: String,
            default: null,
        },
        value: {
            type: String,
            default: '',
        },
        textarea: {
            type: Boolean,
            default: false,
        },
        rows: '',
        mask: {
            type: String,
            default: null,
        },
        emitRawValue: {
            type: Boolean,
            default: false,
        },
    },

    components: {
        Control,
    },

    data() {
        return {
            placeholderLocal: this.placeholder,
        };
    },

    methods: {
        maybeInitMask(mask) {
            const inputmask = this.$refs.inputRef.inputmask;
            let placeholder = this.placeholder;

            if (inputmask) {
                inputmask.remove();
            }

            if (mask) {
                const alias = inputMaskAliases[mask] ?? {
                    mask,
                    placeholder: null,
                };

                Inputmask({
                    mask: alias.mask,
                }).mask(this.$refs.inputRef);

                placeholder = placeholder ?? alias.placeholder;
            }

            this.placeholderLocal = placeholder;
        },
        focus() {
            this.$refs.inputRef.focus();
        },
        onInput(event) {
            const inputmask = event.target.inputmask;
            const maskedValue = event.target.value;
            const unmaskedValue = inputmask ? inputmask.unmaskedvalue() : null;
            const value = this.emitRawValue && inputmask ? unmaskedValue : maskedValue;

            this.$emit('input', value);
            this.$emit('inputAll', {value, maskedValue, unmaskedValue});
        },
    },

    mounted() {
        this.maybeInitMask(this.mask);
    },

    watch: {
        mask(newValue) {
            this.maybeInitMask(newValue);
        },
    },

    inheritAttrs: false,
}
</script>
