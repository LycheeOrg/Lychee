<template>
	<UTooltip :text="$t('gallery.menus.menu')">
		<UButton icon="lucide:menu" color="neutral" variant="ghost" :aria-label="$t('gallery.menus.menu')" @click="openLeftMenu" />
	</UTooltip>
</template>
<script setup lang="ts">
import { useLeftMenuStateStore } from "@/stores/LeftMenuState";
import { storeToRefs } from "pinia";

const leftMenuStore = useLeftMenuStateStore();
const { left_menu_open } = storeToRefs(leftMenuStore);
const openLeftMenu = () => {
	left_menu_open.value = !left_menu_open.value;
};
</script>
