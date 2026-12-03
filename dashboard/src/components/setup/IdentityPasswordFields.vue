<script setup lang="ts">
import { PhEye, PhEyeSlash } from '@phosphor-icons/vue'
import { ref, watchEffect } from 'vue'
import { useI18n } from 'vue-i18n'

withDefaults(defineProps<{ prefix?: string; hideName?: boolean }>(), { prefix: 'setup' })
const name = defineModel<string>('name', { required: true })
const password = defineModel<string>('password', { required: true })
const passwordConfirmation = defineModel<string>('passwordConfirmation', { required: true })
const { t } = useI18n()
const showPassword = ref(false)
const passwordConfirmInput = ref<HTMLInputElement | null>(null)
watchEffect(() => {
  passwordConfirmInput.value?.setCustomValidity(
    passwordConfirmation.value && passwordConfirmation.value !== password.value
      ? t('invitations.password_mismatch')
      : '',
  )
})
</script>
<template>
  <div
    v-if="!hideName"
    class="form-field"
  >
    <label
      class="madlink-dense-label"
      :for="`${prefix}-name`"
      >{{ t('setup.name') }}</label
    >
    <input
      :id="`${prefix}-name`"
      v-model="name"
      type="text"
      required
      autocomplete="name"
      :placeholder="t('setup.name')"
    />
  </div>

  <div class="form-field">
    <label
      class="madlink-dense-label"
      :for="`${prefix}-password`"
      >{{ t('setup.password') }}</label
    >
    <div class="input-reveal">
      <input
        :id="`${prefix}-password`"
        v-model="password"
        :type="showPassword ? 'text' : 'password'"
        required
        minlength="8"
        autocomplete="new-password"
        :placeholder="t('setup.password')"
      />
      <button
        type="button"
        class="reveal-btn"
        :aria-label="t('invitations.show_password')"
        :aria-pressed="showPassword"
        @click="showPassword = !showPassword"
      >
        <PhEyeSlash
          v-if="showPassword"
          :size="16"
        />
        <PhEye
          v-else
          :size="16"
        />
      </button>
    </div>
  </div>

  <div class="form-field">
    <label
      class="madlink-dense-label"
      :for="`${prefix}-password-confirm`"
    >
      {{ t('setup.password_confirmation') }}
    </label>
    <div class="input-reveal">
      <input
        :id="`${prefix}-password-confirm`"
        ref="passwordConfirmInput"
        v-model="passwordConfirmation"
        :type="showPassword ? 'text' : 'password'"
        required
        minlength="8"
        autocomplete="new-password"
        :placeholder="t('setup.password_confirmation')"
      />
    </div>
  </div>
</template>
<style scoped>
.input-reveal {
  position: relative;
}

.input-reveal input {
  padding-right: 40px;
}

.reveal-btn {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  width: 24px;
  height: 24px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--muted-foreground);
  background: none;
  border: none;
  cursor: pointer;
  padding: 0;
}
</style>
