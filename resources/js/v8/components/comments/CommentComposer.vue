<template>
	<div class="flex shrink-0 flex-col gap-2 border-t border-default px-3 py-2">
		<div v-if="replyPhotoId !== null" class="flex items-center gap-2 text-xs text-muted" data-part="reply-chip">
			<span>{{ $t("comments.about") }}</span>
			<Thumb :album-id="albumId" :photo-id="replyPhotoId" type="thumb" class="size-8 rounded object-cover" />
			<UButton
				icon="lucide:x"
				size="xs"
				variant="ghost"
				color="neutral"
				square
				:aria-label="$t('comments.drop_reply')"
				@click="emits('clearReply')"
			/>
		</div>
		<div v-if="isGuest" data-part="guest-name">
			<UInput
				v-model="guestName"
				:maxlength="MAX_GUEST_NAME_LENGTH"
				:placeholder="$t('comments.your_name')"
				:aria-label="$t('comments.your_name')"
				class="w-full"
				@keydown.esc="blurOnEscape"
			/>
		</div>
		<div ref="input" data-part="composer-input">
			<UTextarea
				v-model="content"
				autoresize
				:rows="2"
				:maxrows="8"
				:placeholder="$t('comments.write')"
				:aria-label="$t('comments.write')"
				class="w-full"
				@keydown.enter.ctrl.prevent="send"
				@keydown.enter.meta.prevent="send"
				@keydown.esc="blurOnEscape"
			/>
		</div>
		<div class="flex items-center justify-between gap-2">
			<span class="text-xs" :class="length > MAX_COMMENT_LENGTH ? 'text-error' : 'text-muted'" data-part="counter">
				<template v-if="showCounter(content)">{{ length }} / {{ MAX_COMMENT_LENGTH }}</template>
				<template v-else-if="isGuest">{{ $t("comments.guest_hint") }}</template>
			</span>
			<UButton size="sm" icon="lucide:send" :loading="sending" :disabled="!ready" data-part="send" @click="send">{{
				$t("comments.send")
			}}</UButton>
		</div>
	</div>
</template>

<script setup lang="ts">
/**
 * Feature 133: the writing box (UI-133-01, UI-133-02, UI-133-04). Guests type
 * a name (Q-133-09 A); a reply shows the photo it is about, × drops it.
 * Ctrl or Cmd + Enter sends, Escape leaves the box; `focus()` puts the focus
 * in it, for a reply.
 */
import { computed, useTemplateRef } from "vue";
import Thumb from "@/v8/components/thumbs/Thumb.vue";
import { blurOnEscape, canSend, commentLength, MAX_COMMENT_LENGTH, MAX_GUEST_NAME_LENGTH, showCounter } from "@/v8/utils/comments";

const props = defineProps<{
	albumId: string;
	isGuest: boolean;
	replyPhotoId: string | null;
	sending: boolean;
}>();

const emits = defineEmits<{ send: []; clearReply: [] }>();

const content = defineModel<string>("content", { required: true });
const guestName = defineModel<string>("guestName", { required: true });

const length = computed(() => commentLength(content.value));
const ready = computed(() => !props.sending && canSend(content.value, props.isGuest ? guestName.value : null));

function send(): void {
	if (ready.value) {
		emits("send");
	}
}

const input = useTemplateRef<HTMLElement>("input");

function focus(): void {
	input.value?.querySelector("textarea")?.focus();
}

defineExpose({ focus });
</script>
