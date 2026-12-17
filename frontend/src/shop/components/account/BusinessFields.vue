<script setup lang="ts">
// The fields of a business account: company name, KvK number and VAT number (businessFields() in storefront-account-pages.js).
import AccountField from './AccountField.vue'
import type { BusinessValues } from '../../model'

withDefaults(defineProps<{ values: BusinessValues; required?: boolean }>(), { required: true })
</script>

<template>
  <AccountField name="companyName" label="Bedrijfsnaam" :value="values.companyName" autocomplete="organization" :required="required" />
  <AccountField name="kvkNumber" label="KvK-nummer" :value="values.kvkNumber" autocomplete="off" hint="8 cijfers." :required="required" />
  <AccountField name="vatNumber" label="Btw-nummer (optioneel)" :value="values.vatNumber" autocomplete="off" hint="Bijvoorbeeld NL123456789B01." :required="false" />
</template>
