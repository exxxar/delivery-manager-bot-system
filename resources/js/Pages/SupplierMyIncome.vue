<template>
    <BackBtn/>
    <MyIncome />
</template>

<script>
import MyIncome from '@/Components/Income/MyIncome.vue'
import BackBtn from "@/Components/BackBtn.vue";
export default {
    name: 'SupplierMyIncome',
    components: { MyIncome,BackBtn },
}
</script>
