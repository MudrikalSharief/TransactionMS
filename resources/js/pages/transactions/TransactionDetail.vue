<template>
    <div>
        <LoadingVeil :show="!tx && loading" label="transaction" icon="mdi-file-document-outline" />
        <header class="tx-header mb-4">
            <div class="tx-top">
                <div class="tx-icon" aria-hidden="true">
                    <v-icon size="22" color="white">mdi-file-document-outline</v-icon>
                </div>
                <div class="tx-title-wrap">
                    <div class="tx-meta">
                        <span class="tx-kicker">Transaction Type</span>
                        <span
                            class="tx-type"
                            :title="tx?.transaction_type?.name || 'N/A'"
                        >
                            <v-icon size="14" aria-hidden="true">mdi-shape-outline</v-icon>
                            <span class="tx-type-name">{{ tx?.transaction_type?.name || 'N/A' }}</span>
                        </span>
                    </div>
                    <div class="tx-main">
                        <h1 class="tx-name" :title="tx?.title || 'N/A'">
                            {{ tx?.title || 'N/A' }}
                        </h1>
                        <div v-if="tx?.reference_number" class="tx-codebox">
                            <span class="tx-code" :title="tx.reference_number">{{ tx.reference_number }}</span>
                            <button
                                type="button"
                                class="tx-copy"
                                :class="{ 'is-done': copied }"
                                :aria-label="copied ? 'Copied' : 'Copy transaction code'"
                                @click="copyReference"
                            >
                                <v-icon size="14" aria-hidden="true">{{ copied ? 'mdi-check' : 'mdi-content-copy' }}</v-icon>
                                <span>{{ copied ? 'Copied' : 'Copy' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="tx-actions">
                    <button v-if="canReassignOfficer" type="button" class="tx-back" aria-label="Reassign officer" @click="reassignmentOpen = true">
                        <v-icon size="18" aria-hidden="true">mdi-account-switch-outline</v-icon>
                        <span>Reassign officer</span>
                    </button>
                    <button
                        v-if="tx && canManageArchive"
                        type="button"
                        class="tx-archive"
                        :class="{ 'is-unarchive': isArchived }"
                        :aria-label="isArchived ? 'Unarchive transaction' : 'Archive transaction'"
                        @click="archiveDialogOpen = true"
                    >
                        <v-icon size="18" aria-hidden="true">
                            {{ isArchived ? 'mdi-archive-arrow-up-outline' : 'mdi-archive-outline' }}
                        </v-icon>
                        <span>{{ isArchived ? 'Unarchive' : 'Archive' }}</span>
                    </button>
                    <!-- Tracking slip with a QR code, handed over with the paper:
                         opens a preview, printed from there. -->
                    <button
                        v-if="tx"
                        type="button"
                        class="tx-back"
                        aria-label="Print tracking slip"
                        @click="slipOpen = true"
                    >
                        <v-icon size="18" aria-hidden="true">mdi-printer-outline</v-icon>
                        <span>Print slip</span>
                    </button>
                    <button
                        type="button"
                        class="tx-back"
                        aria-label="Back"
                        @click="goBack"
                    >
                        <v-icon size="18" aria-hidden="true">mdi-arrow-left</v-icon>
                        <span>Back</span>
                    </button>
                </div>
            </div>
            <div v-if="error" class="tx-error">
                <v-alert type="error" variant="tonal" rounded="0" class="ma-0">{{ error }}</v-alert>
            </div>
            <TrackingSlipDialog v-model="slipOpen" :tx="tx" :printed-by="auth.user.value?.name || ''" />
        </header>

        <!-- Covered by LoadingVeil above while the transaction loads. -->

        <div v-if="(tx?.workflow_steps || []).length" class="mb-4">
            <StepProgress
                fluid
                preserve-order
                :steps="flatStationItems"
                :current-step-id="tx.current_step?.id"
                :current-step-code="tx.current_step?.code"
                :details="tx.station_checklist"
                :runs="tx.runs"
                :visited-step-ids="visitedStepIds"
                title="Transaction Stations"
            >
                <template #actions v-if="tx">
                    <v-alert
                        v-if="isArchived"
                        type="info"
                        variant="tonal"
                        class="mb-3"
                    >
                        <v-icon start size="small">mdi-archive-outline</v-icon>
                        This transaction has been archived — view only. Use the
                        Unarchive button above to make it active again.
                    </v-alert>
                    <template v-else>
                    <v-alert
                        v-if="pendingReceipt"
                        type="warning"
                        variant="tonal"
                        class="mb-3"
                    >
                        <div class="font-weight-bold">Waiting to be received — sent by {{ pendingReceipt.performed_by?.name || 'Unknown' }} at {{ fmtDateTime(pendingReceipt.released_at || pendingReceipt.performed_at) }}.</div>
                        <div class="text-caption" v-if="canReceivePending">Click Receive to claim this step. The first user with this role to receive is recorded as the receiver.</div>
                        <div class="text-caption" v-else-if="!canAct">
                            Waiting at {{ pendingReceiptStation }}<template v-if="currentStepIsMine"> — assigned to {{ tx?.officer_assignment?.current_officer?.name || 'another officer' }}</template>.
                        </div>
                        <div class="text-caption" v-else>Waiting at {{ pendingReceiptStation }} — only its staff can receive it.</div>
                        <v-btn v-if="canReceivePending" color="warning" rounded="0" class="mt-2" :loading="receiving" @click="receiveStep">
                            <v-icon start>mdi-inbox-arrow-down</v-icon>
                            Receive Step
                        </v-btn>
                    </v-alert>
                    <v-alert
                        v-if="isDone"
                        type="success"
                        variant="tonal"
                        class="mb-3"
                    >
                        <v-icon start size="small">mdi-flag-checkered</v-icon>
                        This transaction has been finalized — view only.
                    </v-alert>
                    <v-alert
                        v-else-if="noOutgoingRoutes"
                        type="error"
                        variant="tonal"
                        class="mb-3"
                    >
                        <div class="font-weight-bold">This step has no outgoing routes — the transaction can't be released.</div>
                        <div class="text-caption">Link the steps in Workflows (Routes), then publish. Transactions already created stay on the old version — create a new one after publishing.</div>
                        <v-btn v-if="isSuperadmin()" :to="workflowsLink" color="error" variant="outlined" rounded="0" size="small" class="mt-2">
                            <v-icon start size="small">mdi-source-branch</v-icon>
                            Open Workflows
                        </v-btn>
                    </v-alert>
                    <v-alert
                        v-else-if="!canAct"
                        type="info"
                        variant="tonal"
                        class="mb-3"
                    >
                        <template v-if="currentStepIsMine">
                            This step is assigned to
                            <b>{{ tx?.officer_assignment?.current_officer?.name || 'another officer' }}</b>.
                            You can view it, but only its assigned officer can act.
                            <template v-if="canReassignOfficer"> Use Reassign if you need to take over the work.</template>
                        </template>
                        <template v-else>
                            This step is now at
                            <b>{{ tx?.current_step?.office?.name || 'another office' }}</b>.
                            You can view it, but only that office can act.
                        </template>
                    </v-alert>
                    <v-alert
                        v-else-if="!hasActionOptions && !showFinalize && !showCompleteStep"
                        type="info"
                        variant="tonal"
                        class="mb-3"
                    >
                        No actions available for your role on this step (or route
                        conditions not satisfied).
                        <span v-if="currentStepRoles.length" class="d-block mt-1 text-caption">This step requires role(s): <b>{{ currentStepRoles.join(', ') }}</b>.</span>
                    </v-alert>

                    <div v-else>
                        <RouteFlowPreview
                            v-if="hasActionOptions"
                            :prev-step="tx?.previous_step_context?.step ?? null"
                            :current-step="tx?.current_step ?? null"
                            :dest-step="selectedRouteId ? destStepForTitle() : null"
                            :workflow-steps="tx?.workflow_steps || []"
                            :direction="!selectedRouteId ? null : (isJumpSelected ? (isJumpForward ? 'resend' : 'return') : (isReturnSelected ? 'return' : 'forward'))"
                            :has-selection="!!selectedRouteId"
                            :hide-previous="isAtFirstStep"
                        />

                        <v-row class="mt-1" align="stretch">
                            <v-col v-if="hasActionOptions" cols="12" md="6">
                                <ActionDropdown
                                    :model-value="selectedRouteId"
                                    :items="unifiedRouteOptions"
                                    :disabled="saving"
                                    @update:model-value="onSelectAction"
                                />
                            </v-col>
                            <v-col cols="12" :md="hasActionOptions ? 6 : 12" class="d-flex justify-end ga-2" style="flex-wrap: wrap">
                                <!-- Finalize replaced by Complete Step on the last station -->
                                <v-btn
                                    v-if="false"
                                    variant="outlined"
                                    color="grey-darken-3"
                                    rounded="0"
                                    height="100%"
                                    :disabled="saving"
                                    :loading="saving"
                                    @click="finalizeDialog = true"
                                >
                                    Finalize Transaction
                                </v-btn>
                                <v-btn
                                    v-if="showCompleteStep && !isReturnAction"
                                    color="success"
                                    rounded="0"
                                    append-icon="mdi-flag-checkered"
                                    style="width: 100%; flex: 1 1 auto"
                                    height="100%"
                                    :disabled="saving"
                                    :loading="saving"
                                    @click="openComplete()"
                                >
                                    Complete Step
                                </v-btn>
                                <v-btn
                                    v-if="showCompleteStep && isReturnAction"
                                    color="warning"
                                    rounded="0"
                                    append-icon="mdi-chevron-triple-left"
                                    style="width: 100%; flex: 1 1 auto"
                                    height="100%"
                                    :disabled="!selectedRouteId || saving"
                                    :loading="saving"
                                    @click="isJumpSelected && !isReturnAction ? openJump() : openProceed()"
                                >
                                    {{ actionButtonLabel }}
                                </v-btn>
                                <v-btn
                                    v-if="hasActionOptions && !showCompleteStep"
                                    class="action-proceed-btn"
                                    :color="isReturnAction ? 'warning' : isResendAction ? 'purple-darken-2' : 'primary'"
                                    rounded="0"
                                    :append-icon="isReturnAction ? 'mdi-chevron-triple-left' : 'mdi-chevron-triple-right'"
                                    style="width: 100%; flex: 1 1 auto"
                                    height="100%"
                                    :disabled="!selectedRouteId || saving"
                                    :loading="saving"
                                    @click="isJumpSelected && !isReturnAction ? openJump() : openProceed()"
                                >
                                    {{ actionButtonLabel }}
                                </v-btn>
                            </v-col>
                        </v-row>
                    </div>
                    </template>
                </template>
            </StepProgress>
        </div>

        <!-- Checklist card hidden: checking now lives in the Proceed wizard. Flip v-if back to restore. -->
        <v-card rounded="0" elevation="1" class="lgu-card mb-4" v-if="false">
            <v-card-title class="d-flex align-center pa-5">
                <v-avatar color="grey-darken-3" rounded="0" size="40" class="mr-3">
                    <v-icon color="white">mdi-clipboard-check-outline</v-icon>
                </v-avatar>
                <span class="text-h6 font-weight-bold">Checklist</span>
                <v-menu
                    open-on-hover
                    :close-on-content-click="false"
                    max-width="520"
                    location="bottom end"
                    open-delay="250"
                >
                    <template #activator="{ props }">
                        <v-btn
                            icon="mdi-help-circle-outline"
                            variant="text"
                            color="grey-darken-3"
                            v-bind="props"
                            class="ml-1"
                        />
                    </template>
                    <v-card rounded="0">
                        <v-card-title class="text-subtitle-1 font-weight-bold pa-4">
                            Station tracking guide
                        </v-card-title>
                        <v-divider />
                        <v-card-text class="pa-4" style="max-height: 420px; overflow-y: auto;">
                            <ChecklistTrackingGuide
                                :stations="tx.station_checklist"
                                :current-step-id="tx.current_step?.id"
                            />
                        </v-card-text>
                    </v-card>
                </v-menu>
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">

                <v-alert
                    v-if="!(tx?.station_checklist || []).length"
                    type="info"
                    variant="tonal"
                    class="mb-3"
                >
                    No stations in this transaction type yet.
                </v-alert>

                <div v-else class="mb-3">
                    <!-- Station-card missing-files warning hidden: blocking stays in the
                         Proceed modal (upload-required chips + disabled Proceed + backend 422).
                         Remove v-if="false" to restore. -->
                    <v-alert
                        v-if="false && (missingRequiredUploadLabels.length || missingRequiredChecklistLabels.length)"
                        type="warning"
                        variant="tonal"
                        class="mb-3"
                    >
                        <div v-if="missingRequiredUploadLabels.length">
                            Missing files for upload-required items:
                            {{ missingRequiredUploadLabels.join(", ") }}.
                        </div>
                        <div v-if="missingRequiredChecklistLabels.length">
                            Required checklist items not ticked:
                            {{ missingRequiredChecklistLabels.join(", ") }}.
                        </div>
                        You will not be able to release until these are done.
                    </v-alert>

                    <div class="d-flex flex-column" style="min-height: 510px">
                    <v-data-table
                        v-show="!loading"
                        :headers="reqHeaders"
                        :items="journeyRows"
                        item-key="uid"
                        :row-props="rowProps"
                        :items-per-page="5"
                        :items-per-page-options="[5, 10, 25]"
                        density="compact"
                        hover
                        class="lgu-table"
                    >
                        <template v-slot:[`item.station`]="{ item }">
                            <div class="font-weight-medium text-caption">
                                {{ item.station.order_number }}. {{ item.station.name }}
                                <v-chip v-if="isCurrentRow(item)" rounded="0" size="x-small" class="ml-1" variant="tonal" color="primary">here</v-chip>
                            </div>
                            <div class="text-caption text-medium-emphasis">
                                {{ stationOfficeLabel(item.station) }}
                            </div>
                        </template>

                        <template v-slot:[`item.name`]="{ item }">
                            <v-tooltip :disabled="rowRelevant(item)" location="top" max-width="320">
                                <template #activator="{ props }">
                                    <div v-bind="props">
                                        <div class="font-weight-medium" :class="item.is_placeholder ? 'text-medium-emphasis' : ''">
                                            {{ item.definition.name }}
                                            <template v-if="!item.is_placeholder">
                                <v-chip
                                    v-if="item.pivot.is_required"
                                    rounded="0"
                                    size="small"
                                    class="ml-2"
                                    variant="tonal"
                                    color="error"
                                    ><v-icon start size="small">mdi-asterisk</v-icon>required</v-chip
                                >
                                <v-chip
                                    v-else
                                    rounded="0"
                                    size="small"
                                    class="ml-2"
                                    variant="tonal"
                                    color="grey"
                                    ><v-icon start size="small">mdi-minus-circle</v-icon>optional</v-chip
                                >
                                            </template>
                            </div>
                            <div
                                class="text-caption"
                                v-if="item.definition.description"
                            >
                                {{ item.definition.description }}
                            </div>
                                    </div>
                                </template>
                                {{ waitText(item) }}
                            </v-tooltip>
                        </template>

                        <template v-slot:[`item.who`]="{ item }">
                            <div class="d-flex flex-wrap ga-1">
                                <v-chip
                                    v-for="r in (item.station.roles || [])"
                                    :key="r.id || r.code"
                                    rounded="0"
                                    size="x-small"
                                    variant="tonal"
                                    color="grey-darken-3"
                                >
                                    {{ r.name || r.code }}
                                </v-chip>
                                <span v-if="!(item.station.roles || []).length" class="text-caption text-medium-emphasis">—</span>
                            </div>
                        </template>

                        <template v-slot:[`item.status`]="{ item }">
                            <span v-if="item.is_placeholder" class="text-caption text-medium-emphasis">—</span>
                            <template v-else>
                            <v-chip
                                rounded="0"
                                size="small"
                                variant="tonal"
                                :color="item.checked ? 'success' : 'grey'"
                            >
                                <v-icon start size="small">{{ item.checked ? 'mdi-check-circle' : 'mdi-clock-outline' }}</v-icon>
                                {{ item.checked ? "checked" : "unchecked" }}
                            </v-chip>
                            <v-chip v-if="item.attachment_count" rounded="0" size="x-small" variant="tonal" color="grey-darken-3" class="ml-1">
                                <v-icon start size="x-small">mdi-paperclip</v-icon>{{ item.attachment_count }}
                            </v-chip>
                            <div class="text-caption" v-if="item.checked_at">
                                {{ item.checked_by?.name }} •
                                {{ item.checked_at }}
                            </div>
                            <AttachmentList :items="item.attachments || []" :tx-id="route.params.id" is-admin compact :current-step-id="tx?.current_step?.id" @deleted="removeAttachment" />
                            </template>
                        </template>

                        <template v-slot:[`item.actions`]="{ item }">
                            <span v-if="item.is_placeholder" class="text-caption text-medium-emphasis">—</span>
                            <div v-else-if="isCurrentRow(item)" class="d-flex ga-3 justify-end">
                            <v-btn
                                v-if="!item.checked"
                                size="small"
                                color="grey-darken-3"
                                rounded="0"
                                :disabled="savingChecklist || isDone"
                                :loading="
                                    savingChecklist &&
                                    savingRequirementId === item.definition.id
                                "
                                @click="openCheck(item)"
                            >
                                Check
                            </v-btn>

                            <template v-else>
                            <v-tooltip location="top" max-width="320">
                                <template #activator="{ props }">
                                    <v-btn
                                        icon="mdi-help-circle-outline"
                                        size="small"
                                        variant="text"
                                        color="grey-darken-3"
                                        v-bind="props"
                                    />
                                </template>
                                <div class="font-weight-bold text-caption mb-1">Recorded info</div>
                                <div v-for="row in (tx?.current_step_fields || [])" :key="row.definition.id" class="d-flex justify-space-between ga-3">
                                    <span class="text-caption text-medium-emphasis">{{ row.definition.name }}</span>
                                    <span class="text-caption font-weight-bold text-right">{{ displayValue(form[row.definition.code]) }}</span>
                                </div>
                                <div v-if="!(tx?.current_step_fields || []).length" class="text-caption text-medium-emphasis">
                                    No info fields on this station.
                                </div>
                            </v-tooltip>
                            <v-btn
                                size="small"
                                rounded="0"
                                color="warning"
                                :disabled="savingChecklist || !canUncheck(item) || isDone"
                                :loading="
                                    savingChecklist &&
                                    savingRequirementId === item.definition.id
                                "
                                @click="openUncheck(item)"
                            >
                                Uncheck
                            </v-btn>
                            </template>
                            </div>
                        </template>
                    </v-data-table>
                    <TableLoader v-if="loading" label="checklist" icon="mdi-clipboard-check-outline" compact style="flex: 1 1 auto" />
                    </div>
                </div>
            </v-card-text>
        </v-card>

        <!-- Step Form card hidden: entry lives in the Check/Proceed modals. Flip v-if back to restore. -->
        <v-card rounded="0" elevation="1" class="lgu-card mb-4" v-if="false">
            <v-card-title class="d-flex align-center pa-5">
                <v-avatar color="grey-darken-3" rounded="0" size="40" class="mr-3">
                    <v-icon color="white">mdi-form-textbox</v-icon>
                </v-avatar>
                <span class="text-h6 font-weight-bold">Step Form</span>
            </v-card-title>
            <v-divider />
            <v-card-text class="pa-4">

                <v-alert
                    v-if="!tx.current_step_fields?.length"
                    type="info"
                    variant="tonal"
                    class="mb-3"
                >
                    No fields assigned to this step.
                </v-alert>

                <v-row v-else>
                    <StepInfoFields :fields="tx.current_step_fields" :form="form" />
                </v-row>

            </v-card-text>
        </v-card>

        <HistoryAttachmentsTabs
            v-if="tx || loading"
            :runs="tx?.runs || []"
            :assignment-history="tx?.assignment_history || []"
            :loading="loading"
            :is-done="!!tx?.is_done"
            :tx-id="route.params.id"
            is-admin
            :attachments="tx?.attachments || []"
            :workflow-steps="tx?.workflow_steps || []"
            :workflow-routes="tx?.workflow_routes || []"
            :current-step-id="tx?.current_step?.id"
            @deleted="removeAttachment"
        />

        <OfficerReassignmentDialog v-if="isSuperadmin() || isOfficeAdmin" v-model="reassignmentOpen" :tx-id="route.params.id" @saved="onOfficerReassigned" @unavailable="load" />

        <v-dialog v-model="remarksDialog" max-width="560">
            <v-card class="pm-dialog" flat>
                <ProceedModalHeader
                    :tx="tx"
                    :prefix="modalHeaderPrefix"
                    :destination-name="modalHeaderDestinationName"
                    :destination-office="modalHeaderDestinationOffice"
                    :fallback-title="displayModalTitle"
                    @close="remarksDialog = false"
                >
                    <template #actions>
                        <button
                            v-if="!isCompleting && !isAtFirstStep"
                            type="button"
                            class="pm-head-btn"
                            @click="toggleWizardMode"
                        >
                            <v-icon size="14">{{ isReturnMode ? 'mdi-arrow-right' : 'mdi-arrow-left' }}</v-icon>
                            {{ isReturnMode ? 'Release' : 'Return' }}
                        </button>
                    </template>
                </ProceedModalHeader>
                <div class="pm-body">
                    <ProceedWizard
                        ref="wizardRef"
                        v-model:step="wizardStep"
                        v-model:remarks="remarks"
                        v-model:proceed-attachments="proceedAttachments"
                        v-model:attachment-name="attachmentName"
                        :tx-id="route.params.id"
                        is-admin
                        :current-step-id="tx?.current_step?.id"
                        :requirements="tx?.current_step_requirements || []"
                        :existing-attachments="tx?.attachments || []"
                        :current-step-order="tx?.current_step?.order_number"
                        :workflow-steps="tx?.workflow_steps || []"
                        :checklist="effectiveChecklist"
                        :fields="tx?.current_step_fields"
                        :form="form"
                        v-model:step-data-form="stepDataForm"
                        v-model:flagged="returnFlags"
                        :step-data="tx?.current_step_data || []"
                        :prev-context="tx?.previous_step_context || null"
                        :selected-action-label="isCompleting ? 'Complete Step' : selectedActionLabel"
                        :selected-route-id="isCompleting ? null : selectedRouteId"
                        :is-return-selected="isCompleting ? false : (isReturnMode || isReturnSelected)"
                        :is-completing="isCompleting"
                        :show-checklist="isCompleting ? true : !skipReview"
                        :requirements-tab-disabled="requirementsTabBlocked"
                        :missing-required-upload-labels="missingRequiredUploadLabels"
                        :missing-required-tick-labels="missingRequiredTickLabels"
                        :missing-required-checklist-labels="isCompleting ? missingRequiredCompleteLabels : missingRequiredChecklistLabels"
                        :missing-required-fields="missingRequiredFields"
                        :execute-error="executeError"
                        :saving="saving"
                        :saving-checklist="savingChecklist"
                        :saving-checklist-item-id="savingChecklistItemId"
                        :saving-requirement-id="savingRequirementId"
                        :remarks-label="isReturnMode ? 'Reason for returning (required)' : (autoReturnInfo?.sender ? `Reply to ${autoReturnInfo.sender} (optional)` : 'Remarks (optional)')"
                        remarks-placeholder="Explain what you changed or fixed"
                        attachments-title="Additional files"
                        modern
                        @toggle-requirement="onWizardToggle"
                        @return-missing="returnForMissing"
                        @toggle-checklist="onWizardChecklistToggle"
                        @requirement-uploaded="refreshTxPreservingForm"
                        @attachment-deleted="removeAttachment"
                    >
                        <template #after-tabs>
                            <div
                                v-if="isReturnMode && (wizardStep === 2 || !returnHasDetailsPage)"
                                class="mb-4"
                                data-pm-task="Return destination"
                            >
                                <ActionDropdown
                                    :model-value="selectedRouteId"
                                    :items="returnPickerOptions"
                                    label="Select return destination"
                                    placeholder="Choose a station"
                                    required
                                    :disabled="saving"
                                    @update:model-value="onSelectAction"
                                />
                            </div>
                        </template>
                    </ProceedWizard>
                </div>
                <ProceedModalFooter
                    :tasks="modalTasks"
                    :busy="saving"
                    :primary-label="modalPrimaryLabel"
                    :primary-tone="modalPrimaryTone"
                    :primary-disabled="modalPrimaryDisabled"
                    :show-primary="showModalPrimary"
                    :show-back="showModalBack"
                    :show-next="showModalNext"
                    :next-disabled="saving || savingChecklist || requirementsTabBlocked"
                    @cancel="remarksDialog = false"
                    @back="wizardStep = 1"
                    @next="goWizardNext"
                    @primary="onModalPrimary"
                />
            </v-card>
        </v-dialog>

        <JumpBackDialog
            v-model:open="jumpDialog"
            :tx="tx"
            :tx-id="route.params.id"
            is-admin
            :current-step-id="tx?.current_step?.id"
            :current-label="jumpCurrentLabel"
            :destination-label="jumpDestinationLabel"
            :destination-name="jumpDestinationName"
            :destination-office="jumpDestinationOffice"
            :subject="tx?.title || ''"
            :saving="saving"
            :is-forward="isJumpForward"
            :checklist="tx?.current_step_checklist || []"
            :resend-checklist="resendChecklist"
            @confirm="confirmJump"
        />

        <ConfirmActionDialog
            v-model:open="finalizeDialog"
            title="Finalize transaction?"
            message="This marks the transaction done and locks it to view-only."
            confirm-label="Finalize Transaction"
            confirm-color="success"
            :saving="saving"
            @confirm="finalizeTx"
        />

        <ArchiveActionDialog
            v-model:open="archiveDialogOpen"
            :mode="archiveMode"
            :transaction="tx"
            :saving="archiveSaving"
            @confirm="confirmArchiveAction"
        />

        <v-dialog v-model="checkDialog" max-width="700">
            <v-card rounded="xl" style="overflow: hidden">
                <v-card-title>Check: {{ checkTarget?.definition?.name }}</v-card-title>
                <v-divider />
                <v-card-text>
                    <div class="text-body-2 mb-3">Tick this item as done?</div>
                    <v-divider class="my-3" />
                    <AttachmentUploader
                        :tx-id="route.params.id"
                        is-admin
                        :requirement-id="checkTarget?.definition?.id"
                        v-model="checkAttachments"
                        :disabled="isDone"
                        file-action="download"
                        @deleted="removeAttachment"
                    />
                    <v-expansion-panels variant="accordion" class="mt-3">
                        <v-expansion-panel rounded="0" :title="checkInfoTitle">
                            <template #text>
                                <StepInfoFields :fields="tx?.current_step_fields" :form="form" />
                                <div v-if="!(tx?.current_step_fields || []).length" class="text-caption text-medium-emphasis">
                                    N/A — no info fields on this station.
                                </div>
                                <v-alert v-if="missingRequiredFields.length" type="warning" variant="tonal" class="mt-3">
                                    Required before checking: {{ missingRequiredFields.join(", ") }}.
                                </v-alert>
                                <v-alert v-else type="info" variant="tonal" class="mt-3">
                                    Anything entered is kept on this page and saved together when you release.
                                </v-alert>
                            </template>
                        </v-expansion-panel>
                    </v-expansion-panels>
                </v-card-text>
                <v-divider />
                <v-card-actions class="justify-end">
                    <v-btn variant="text" @click="checkDialog = false">Cancel</v-btn>
                    <v-btn color="grey-darken-3" rounded="0" :loading="savingChecklist" :disabled="missingRequiredFields.length > 0" @click="confirmCheck">Check item</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog v-model="uncheckDialog" max-width="600">
            <v-card rounded="xl" style="overflow: hidden">
                <v-card-title>Uncheck: {{ uncheckTarget?.definition?.name }}</v-card-title>
                <v-divider />
                <v-card-text>
                    <div class="text-subtitle-2 font-weight-bold mb-2">Recorded info (kept as-is)</div>
                    <div v-for="row in (tx?.current_step_fields || [])" :key="row.definition.id" class="d-flex justify-space-between ga-3 py-1">
                        <span class="text-caption text-medium-emphasis">{{ row.definition.name }}</span>
                        <span class="text-caption font-weight-bold text-right">{{ displayValue(form[row.definition.code]) }}</span>
                    </div>
                    <div v-if="!(tx?.current_step_fields || []).length" class="text-caption text-medium-emphasis">
                        N/A — no info fields on this station.
                    </div>
                </v-card-text>
                <v-divider />
                <v-card-actions class="justify-end">
                    <v-btn variant="text" @click="uncheckDialog = false">Cancel</v-btn>
                    <v-btn color="warning" rounded="0" :loading="savingChecklist" @click="confirmUncheck">Uncheck item</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>

    </div>
</template>

<script setup>
import { onMounted, ref, computed, watch, onUnmounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useTransactions } from "@/composables/useTransactions";
import { useAuth, isOfficeAdminUser, userKind } from "@/composables/useAuth";
import { useApi } from "@/composables/useApi";
import TableLoader from '@/components/TableLoader.vue';
import LoadingVeil from '@/components/LoadingVeil.vue';
import StepProgress from '@/components/StepProgress.vue';
import ActionDropdown from '@/components/ActionDropdown.vue';
import RouteFlowPreview from '@/components/RouteFlowPreview.vue';
import JumpBackDialog from '@/components/JumpBackDialog.vue';
import ConfirmActionDialog from '@/components/ConfirmActionDialog.vue';
import ArchiveActionDialog from '@/components/ArchiveActionDialog.vue';
import ChecklistTrackingGuide from '@/components/ChecklistTrackingGuide.vue';
import StepInfoFields from '@/components/StepInfoFields.vue';
import ProceedWizard from '@/components/ProceedWizard.vue';
import ProceedModalHeader from '@/components/ProceedModalHeader.vue';
import ProceedModalFooter from '@/components/ProceedModalFooter.vue';
import AttachmentUploader from '@/components/AttachmentUploader.vue';
import AttachmentList from '@/components/AttachmentList.vue';
import HistoryAttachmentsTabs from '@/components/HistoryAttachmentsTabs.vue';
import OfficerReassignmentDialog from '@/components/OfficerReassignmentDialog.vue';
import { fmtDateTime } from '@/utils/dates';
import TrackingSlipDialog from '@/components/TrackingSlipDialog.vue';
import { toast } from '@/composables/useToast';

const route = useRoute();
const router = useRouter();
const { api } = useApi();
const { getOne, execute, receive, gotoStation: gotoStationApi, finalize: finalizeApi, archive, unarchive } = useTransactions();

const tx = ref(null);
const reassignmentOpen = ref(false);
// Tracking slip preview (QR to the tracking page), printed from the dialog.
const slipOpen = ref(false);
const availableActions = ref([]);
const saving = ref(false);
const loading = ref(true);
const error = ref("");
const executeError = ref("");
const archiveDialogOpen = ref(false);
const archiveSaving = ref(false);

// Header reference-code copy feedback.
const copied = ref(false);
let copiedTimer = null;

function goBack() {
    const from = String(route.query.from || "");

    // Staff details live under /portal; never send them to the admin list.
    if (userKind(auth.user.value) === "staff") {
        if (from === "portal-archive") {
            router.push("/portal/history");
        } else if (from === "portal-approvals") {
            router.push("/portal/approvals");
        } else if (from === "portal-action") {
            router.push({ path: "/portal/transactions", query: { tab: "action" } });
        } else {
            router.push("/portal/transactions");
        }
        return;
    }

    router.push(from === "archive" ? "/transactions/archive" : "/transactions");
}

async function copyReference() {
    const text = String(tx.value?.reference_number || "").trim();
    if (!text) return;
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);
        } else {
            const el = document.createElement("textarea");
            el.value = text;
            el.setAttribute("readonly", "");
            el.style.position = "fixed";
            el.style.opacity = "0";
            document.body.appendChild(el);
            el.select();
            document.execCommand("copy");
            el.remove();
        }
        copied.value = true;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => {
            copied.value = false;
        }, 1600);
    } catch {
        // Clipboard access can be denied; leave the label unchanged.
    }
}

watch(() => tx.value?.reference_number, () => {
    copied.value = false;
});

function formatApiError(e, fallback) {
    const errs = e?.response?.data?.errors;
    if (errs) {
        const detail = Object.values(errs).flat().join(" ");
        if (detail) return `${e?.response?.data?.message || fallback} ${detail}`;
    }
    return e?.response?.data?.message || fallback;
}

const remarksDialog = ref(false);
// Return reason captured when a backward receive auto-opens Proceed.
// Shown under the modal title; cleared whenever the modal closes so
// manual Proceed opens never show a stale banner.
const autoReturnInfo = ref(null);
watch(remarksDialog, (open) => { if (!open) { autoReturnInfo.value = null; isCompleting.value = false; wizardMode.value = 'proceed'; stashedProceedAttachments.value = null; } });
const wizardStep = ref(1);
// UI-only Proceed/Return mode toggle in the Proceed modal (no backend:
// return mode reuses the same wizard shell with return styling/copy).
const wizardMode = ref('proceed');
const isReturnMode = computed(() => wizardMode.value === 'return');
const returnModalTitle = computed(() => {
    const dest = destStepForTitle();
    if (selectedRouteId.value && isReturnAction.value && dest) {
        const n = dest?.order_number ?? '';
        const name = dest?.name || dest?.code || '';
        if (n !== '' || name) return `Return to Step ${n} · ${name}`.trim();
    }
    const cur = tx.value?.current_step;
    const n = cur?.order_number ?? '';
    const name = cur?.name || cur?.code || '';
    return (n !== '' || name) ? `Return from Step ${n} · ${name}`.trim() : 'Return';
});
const displayModalTitle = computed(() => {
    if (isReturnMode.value) return returnModalTitle.value;
    if (isCompleting.value) return completeModalTitle.value;
    return proceedModalTitle.value;
});
// Stash the forward pick before Return clears it, so toggling back to
// Proceed restores "Proceed to ..." instead of plain "Proceed".
const stashedProceedRouteId = ref(null);
// Same stash idea for the staged "Additional files": entering Return
// clears the list; toggling back restores Proceed's.
const stashedProceedAttachments = ref(null);
function defaultForwardRouteId() {
    const forwards = forwardActions.value || [];
    if (!forwards.length) return null;
    if (forwards.length === 1) return forwards[0].route_id;
    const curOrder = Number(tx.value?.current_step?.order_number);
    if (Number.isFinite(curOrder)) {
        const next = forwards.find((a) => Number(a?.to_step?.order_number) === curOrder + 1);
        if (next) return next.route_id;
    }
    return forwards[0].route_id;
}
function toggleWizardMode() {
    const toReturn = !isReturnMode.value;
    wizardMode.value = toReturn ? 'return' : 'proceed';
    // Return stages uploads on the Requirements page — move the stepper
    // dot there. Proceed restarts on Review (or Requirements for step 1).
    if (toReturn) {
        // Remember the forward pick so Proceed toggle-back restores it.
        if (selectedRouteId.value != null && !isReturnAction.value) {
            stashedProceedRouteId.value = selectedRouteId.value;
        }
        // Return's "Additional files" starts empty — only files the user
        // uploads or links there. The returning step's own files still
        // travel back (stamped server-side), so nothing is orphaned.
        stashedProceedAttachments.value = [...(proceedAttachments.value || [])];
        proceedAttachments.value = [];
        // Checklist is skipped on return — land straight on Requirements.
        const hasReqPage = (tx.value?.current_step_requirements || []).length > 0
            || (tx.value?.current_step_data || []).length > 0;
        wizardStep.value = hasReqPage ? 2 : 1;
    } else {
        wizardStep.value = 1;
        // Restore the forward pick; auto-pick next step when nothing valid.
        if (selectedRouteId.value == null || isReturnAction.value) {
            const stash = stashedProceedRouteId.value;
            const stashValid = stash != null && (
                (forwardActions.value || []).some((a) => Number(a.route_id) === Number(stash)) ||
                (jumpRouteOptions.value || []).some((o) => String(o.value) === String(stash) && o.is_forward)
            );
            selectedRouteId.value = stashValid ? stash : defaultForwardRouteId();
        }
        // Back to Proceed: restore the staged list Return replaced, or the
        // fresh-Proceed default when Return was opened directly.
        proceedAttachments.value = stashedProceedAttachments.value != null
            ? [...stashedProceedAttachments.value]
            : proceedDefaultAttachments();
    }
    // Entering Return must force a choice — never inherit a forward
    // selection (that's why Step 3 looked "stuck" on Step 1).
    if (toReturn && !isReturnAction.value) {
        selectedRouteId.value = null;
    }
}
const wizardRef = ref(null);
const selectedRouteId = ref(null);
// Steps the paper already passed (meta.visited_step_ids). Powers the
// yellow tracker nodes + the "Return to Step N" jump options.
const visitedStepIds = ref([]);
const normalizeText = (value) => String(value ?? '').trim().toLowerCase();
// Finalized transactions are view-only (backend rejects all writes).
const isDone = computed(() => !!(tx.value?.is_done));
const isArchived = computed(() => !!(tx.value?.is_archive));
const archiveMode = computed(() => (tx.value?.is_archive ? 'unarchive' : 'archive'));
const isEndStep = computed(() => !!(tx.value?.current_step?.is_end));
// Office admins can view and reassign any station at their office, but the
// server only exposes step actions while the current visit is unassigned or
// theirs.
const canAct = computed(() => tx.value?.officer_assignment?.can_act !== false);
const showFinalize = computed(() => canAct.value && isEndStep.value && !isDone.value && !isArchived.value && !pendingReceipt.value && !returnSourceStepId.value);
// Complete Step replaces Finalize on the last station: green button that
// opens the checklist modal, then finalizes. No outgoing routes needed.
const isCompleting = ref(false);
const showCompleteStep = computed(() => canAct.value && isEndStep.value && !isDone.value && !isArchived.value && !pendingReceipt.value && !returnSourceStepId.value);
const completeModalTitle = computed(() => {
    const cur = tx.value?.current_step;
    const n = cur?.order_number ?? '';
    const name = cur?.name || cur?.code || '';
    return (n !== '' || name) ? `Complete Step ${n} · ${name}`.trim() : 'Complete Step';
});
const hasActionOptions = computed(() => canAct.value && (
    (availableActions.value || []).length > 0 || (jumpRouteOptions.value || []).length > 0
));
const finalizeDialog = ref(false);
// Jump selections are strings ("jump:<stepId>"); route ids stay numbers.
const isJumpSelected = computed(() =>
    typeof selectedRouteId.value === 'string' && selectedRouteId.value.startsWith('jump:'),
);
const jumpStepId = computed(() =>
    isJumpSelected.value ? Number(String(selectedRouteId.value).split(':')[1]) : null,
);
const isReturnSelected = computed(() =>
    !isJumpSelected.value &&
    (availableActions.value || []).some(
        (a) => Number(a.route_id) === Number(selectedRouteId.value) && !!a.is_return_route,
    ),
);
// Step 1 → step 2 shows requirements only: hide the checklist in the wizard
// and skip its gating. Every other transition is unchanged.
const isFirstStepTransition = computed(() =>
    !isReturnSelected.value &&
    !isJumpSelected.value &&
    Number(tx.value?.current_step?.order_number) === 1 &&
    Number(selectedAction.value?.to_step?.order_number) === 2,
);
// Step 1 stations skip the Review page entirely: step 1 holds no
// predecessor checklist, so Review would only ever be its empty state.
// Exception (frontend-only return review): after a backward return into
// Step 1 (e.g. 3 -> 1) the receiver must re-verify the returned files,
// so Review shows a synthesized checklist built from the return run.
const isAtFirstStep = computed(() => Number(tx.value?.current_step?.order_number) === 1);
// Local ticks for the synthesized return-review rows (no checklist_override
// ids exist on Step 1, so these never call the checklist check API).
const returnReviewTicks = ref({});
const returnReviewBase = computed(() => {
    if (Number(tx.value?.current_step?.order_number) !== 1) return [];
    const ctx = tx.value?.previous_step_context;
    const prevStepId = Number(ctx?.step?.id || 0);
    if (!prevStepId) return [];
    const norm = (s) => String(s || '').trim().toLowerCase();
    const txAtts = tx.value?.attachments || [];
    const station = (tx.value?.station_checklist || []).find((s) => Number(s?.step?.id) === prevStepId);
    const flagged = ctx?.run?.flagged_items || [];
    const attsForReq = (code, name, reqId) => {
        const matchesReq = (a) => {
            if (reqId && Number(a.requirement_definition_id) === Number(reqId)) return true;
            const c = norm(code);
            const rc = norm(a.requirement?.code);
            const rn = norm(a.requirement?.name);
            if (c && (rc === c)) return true;
            const n = norm(name);
            if (n && (rn === n)) return true;
            return false;
        };
        // Prefer the returning station's own copy, then fall back to the
        // whole transaction: a flag may point at a requirement owned by an
        // earlier station, and that is where the returned file lives.
        const local = txAtts.filter((a) => Number(a.workflow_step_id) === prevStepId && matchesReq(a));
        const picked = local.length ? local : txAtts.filter(matchesReq);
        return picked.map((a) => ({
            id: a.id,
            original_name: a.original_name,
            label: a.label,
            mime: a.mime,
            size_bytes: a.size_bytes,
            requirement_definition_id: a.requirement_definition_id,
            uploaded_by: a.uploaded_by,
            created_at: a.created_at,
            download_url: a.download_url,
            view_url: a.view_url,
        }));
    };
    const rows = [];
    const pushRow = (key, name, code, description, attachments) => {
        if (!name && !code) return;
        const id = `return-${key}`;
        rows.push({
            id,
            requirement_definition_id: null,
            name: name || code,
            code: code || '',
            description: description || '',
            is_required: true,
            display_order: rows.length,
            checked: !!returnReviewTicks.value[id],
            flagged_on_return: true,
            prev_step: ctx?.step || null,
            prev_checked: true,
            attachments: attachments || [],
            attachment_count: (attachments || []).length,
        });
    };
    if (Array.isArray(flagged) && flagged.length) {
        flagged.forEach((f, i) => {
            const code = String(f?.code || '').trim();
            const name = String(f?.name || '').trim();
            const reqId = f?.requirement_definition_id ?? null;
            const match = (station?.requirements || []).find((r) =>
                (code && norm(r?.definition?.code) === norm(code)) ||
                (name && norm(r?.definition?.name) === norm(name)) ||
                (reqId && Number(r?.definition?.id) === Number(reqId)),
            );
            const label = match?.definition?.name || name || code || `Returned item ${i + 1}`;
            const rCode = match?.definition?.code || code || '';
            const atts = attsForReq(rCode || code, label, match?.definition?.id ?? reqId);
            pushRow(`flag-${norm(rCode || code) || norm(label) || i}`, label, rCode, `Returned from Station ${ctx?.step?.order_number ?? ''}`.trim(), atts);
        });
    } else if ((station?.requirements || []).length) {
        station.requirements.forEach((r) => {
            const label = r?.definition?.name || r?.definition?.code || 'Returned file';
            const code = r?.definition?.code || '';
            const atts = attsForReq(code, label, r?.definition?.id);
            pushRow(`req-${norm(code) || norm(label)}`, label, code, `Returned from Station ${ctx?.step?.order_number ?? ''}`.trim(), atts);
        });
    }
    // Move-level Additional files from the returning station each get their
    // own row so every returned file is explicitly ticked.
    for (const a of (ctx?.attachments || [])) {
        pushRow(`file-${a.id}`, a.original_name || a.label || 'Returned file', '', `Returned from Station ${ctx?.step?.order_number ?? ''}`.trim(), [{
            id: a.id,
            original_name: a.original_name,
            label: a.label,
            mime: a.mime,
            size_bytes: a.size_bytes,
            requirement_definition_id: a.requirement_definition_id,
            uploaded_by: a.uploaded_by,
            created_at: a.created_at,
            download_url: a.download_url,
            view_url: a.view_url,
        }]);
    }
    return rows;
});

// Latest move into the current step. When that move was a return, its
// source station is the only valid resend destination. This is dynamic:
// 5 -> 1 allows only Step 5, 4 -> 1 allows only Step 4, 5 -> 3 allows only
// Step 5, and so on. Once the paper is resent, the latest move into the
// current step is no longer a return, so the rule clears itself.
const latestReturnRun = computed(() => {
    const currentStepId = Number(tx.value?.current_step?.id);
    if (!currentStepId) return null;
    const runs = [...(tx.value?.runs || [])].sort((a, b) => {
        const at = Date.parse(a?.performed_at || '') || 0;
        const bt = Date.parse(b?.performed_at || '') || 0;
        return at - bt || Number(a?.id || 0) - Number(b?.id || 0);
    });
    const last = [...runs].reverse().find(
        (run) => Number(run?.to_step?.id ?? run?.to_step_id) === currentStepId,
    );
    return normalizeText(last?.action_code) === 'return' ? last : null;
});

const returnSourceStepId = computed(() => {
    const run = latestReturnRun.value;
    const fromId = Number(run?.from_step?.id ?? run?.from_step_id);
    return Number.isFinite(fromId) && fromId > 0 ? fromId : null;
});

// Optional returned checklist for the resend dialog. Rows are the items the
// returning station flagged (or, when nothing was flagged, its checklist
// requirements) plus any additional files that came back. Nothing here is
// mandatory: the resender can resend as-is or upload a corrected file.
const resendChecklist = computed(() => {
    const run = latestReturnRun.value;
    if (!run) return [];
    const returningStep = run.from_step || null;
    const returningStepId = Number(returningStep?.id ?? run.from_step_id);
    const returningLabel = `Returned from Step ${returningStep?.order_number ?? ''}${returningStep?.name ? ` · ${returningStep.name}` : ''}`;
    const flags = Array.isArray(run.flagged_items) ? run.flagged_items : [];
    const rows = [];
    const seen = new Set();

    const pushRow = (row) => {
        if (!row?.key || seen.has(row.key)) return;
        seen.add(row.key);
        rows.push({
            ...row,
            description: returningLabel,
            is_required: false,
        });
    };
    const ownerFor = (reqId, code, name) => {
        for (const station of (tx.value?.station_checklist || [])) {
            const match = (station?.requirements || []).find((r) => {
                const def = r?.definition || {};
                if (reqId != null && Number(def.id) === Number(reqId)) return true;
                if (code && normalizeText(def.code) === normalizeText(code)) return true;
                if (name && normalizeText(def.name) === normalizeText(name)) return true;
                return false;
            });
            if (match) {
                return { step: station.step || null, definition: match.definition || null };
            }
        }
        return null;
    };
    const filesFor = (reqId, code, name) => {
        const found = [];
        const seenFiles = new Set();
        for (const a of (tx.value?.attachments || [])) {
            const matches = (reqId != null && Number(a.requirement_definition_id) === Number(reqId))
                || (code && normalizeText(a.requirement?.code) === normalizeText(code))
                || (name && normalizeText(a.requirement?.name) === normalizeText(name));
            if (!matches || seenFiles.has(Number(a.id))) continue;
            seenFiles.add(Number(a.id));
            found.push(a);
        }
        return found;
    };

    if (flags.length) {
        flags.forEach((flag, index) => {
            const code = String(flag?.code || '').trim();
            const name = String(flag?.name || '').trim();
            const reqId = flag?.requirement_definition_id ?? null;
            const owner = ownerFor(reqId, code, name);
            const label = owner?.definition?.name || name || code || `Returned item ${index + 1}`;
            const resolvedCode = owner?.definition?.code || code || '';
            const resolvedId = owner?.definition?.id ?? reqId;
            pushRow({
                key: `flag-${normalizeText(resolvedCode) || normalizeText(label) || index}`,
                name: label,
                code: resolvedCode,
                requirement_definition_id: resolvedId,
                owner_step: owner?.step || null,
                attachments: filesFor(resolvedId, resolvedCode || code, label),
            });
        });
    } else if (returningStepId) {
        const station = (tx.value?.station_checklist || []).find(
            (s) => Number(s?.step?.id) === returningStepId,
        );
        for (const r of (station?.requirements || [])) {
            const label = r?.definition?.name || r?.definition?.code || 'Returned file';
            const code = r?.definition?.code || '';
            const reqId = r?.definition?.id ?? null;
            const owner = ownerFor(reqId, code, label);
            pushRow({
                key: `req-${normalizeText(code) || normalizeText(label)}`,
                name: label,
                code,
                requirement_definition_id: reqId,
                owner_step: owner?.step || returningStep,
                attachments: filesFor(reqId, code, label),
            });
        }
    }

    // Move-level Additional files from the returning station. Files already
    // shown under a checklist row are not repeated here.
    for (const a of (run.attachments || [])) {
        const alreadyShown = rows.some((row) => (row.attachments || []).some(
            (file) => Number(file.id) === Number(a.id),
        ));
        if (alreadyShown) continue;
        pushRow({
            key: `file-${a.id}`,
            name: a.original_name || a.label || 'Returned file',
            code: '',
            requirement_definition_id: null,
            owner_step: null,
            attachments: [a],
        });
    }

    return rows;
});
const isReturnedToFirstStep = computed(() => {
    if (!isAtFirstStep.value) return false;
    if (!returnReviewBase.value.length) return false;
    const runs = tx.value?.runs || [];
    if (!runs.length) return !!tx.value?.previous_step_context?.step?.id;
    const curId = Number(tx.value?.current_step?.id);
    const last = [...runs].sort((a, b) => Number(a.id) - Number(b.id)).pop();
    if (!last) return false;
    const toId = Number(last.to_step?.id ?? last.to_step_id ?? 0);
    if (toId !== curId) return false;
    const fromOrd = Number(last.from_step?.order_number);
    const toOrd = Number(last.to_step?.order_number);
    if (Number.isFinite(fromOrd) && Number.isFinite(toOrd)) return fromOrd > toOrd;
    return Number(last.from_step?.id) !== curId;
});
const effectiveChecklist = computed(() => isReturnedToFirstStep.value ? returnReviewBase.value : (tx.value?.current_step_checklist || []));
const skipReview = computed(() => (isFirstStepTransition.value || isAtFirstStep.value) && !isReturnedToFirstStep.value);
// Dropdown selection: the '__clear' entry ("CANCEL") maps back
// to null so the box always shows a real destination or the placeholder.
function onSelectAction(v) {
    jumpTarget.value = null;
    selectedRouteId.value = v === '__clear' ? null : v;
}
// Drop a selection that no longer exists in the refreshed action list.
// Otherwise the closed select renders the raw route id (e.g. "42") with
// no matching label after a move or a condition flip.
function pruneSelectedRoute() {
    if (selectedRouteId.value == null) return;
    const routeOk = (availableActions.value || []).some(
        (a) => Number(a.route_id) === Number(selectedRouteId.value),
    );
    const jumpOk = (jumpRouteOptions.value || []).some(
        (o) => String(o.value) === String(selectedRouteId.value),
    );
    if (!routeOk && !jumpOk) selectedRouteId.value = null;
}
// Single-step mode: no requirements on this station, skip page 1 entirely.
const hasProceedRequirements = computed(
    () => (tx.value?.current_step_requirements || []).length > 0,
);
const isSingleStepProceed = computed(() => !hasProceedRequirements.value);
// Return's "Additional files" starts empty: only what the user adds there
// is listed. Returned evidence is not lost — the from-step's own files are
// stamped to the return run by the engine.
// Proceed default for staged "Additional files": list the current step's
// pending move-level files (not yet stamped to a run). Requirement files
// already show in their own sections, and stamped files have already
// travelled, so both stay out to avoid sending anything twice.
function proceedDefaultAttachments() {
    return currentStepAttachments().filter(
        (a) => a.step_run_id == null || a.step_run_id === undefined,
    );
}
const remarks = ref("");
const proceedAttachments = ref([]);
// Structured return flags (flag pills): sent as flagged_items on execute,
// never written into remarks text. Reset after each move.
const returnFlags = ref([]);
const attachmentName = ref("");
const checkAttachments = ref([]);

const form = ref({});

// Step-data draft keyed by definition code (e.g. receipt_number),
// prefilled from the latest saved value per definition.
const stepDataForm = ref({});

function hydrateStepDataForm() {
    const next = {};
    for (const row of tx.value?.current_step_data ?? []) {
        const code = row?.definition?.code;
        if (!code) continue;
        next[code] = row.value ?? "";
    }
    stepDataForm.value = next;
}

const auth = useAuth();

const isOfficeAdmin = computed(() => isOfficeAdminUser(auth.user.value));
const canReassignOfficer = computed(() => (isSuperadmin() || isOfficeAdmin.value) && tx.value?.officer_assignment?.can_reassign);
const canManageArchive = computed(() => isSuperadmin() || isOfficeAdmin.value);
// The current step is parked at the signed-in user's office.
const currentStepIsMine = computed(() => {
    const u = auth.user.value;
    const stepOfficeId = tx.value?.current_step?.office_id ?? null;
    const mine = u?.office?.id ?? u?.office_id ?? null;
    return stepOfficeId != null && mine != null && Number(stepOfficeId) === Number(mine);
});

const savingChecklist = ref(false);
const savingChecklistItemId = ref(null);
const savingRequirementId = ref(null);

const reqHeaders = [
    { title: "Station", key: "station", sortable: false },
    { title: "Requirement", key: "name", sortable: false },
    { title: "Who", key: "who", sortable: false },
    { title: "Status", key: "status", sortable: false },
    { title: "", key: "actions", sortable: false },
];

// Full journey: every station appears in one table, even stations with
// no checklist labels (placeholder row). Rows outside the viewer's roles
// are dimmed with a wait hint; Check/Uncheck stays on the current station
// only (backend enforces the same rule). Placeholders never block Proceed.
const journeyRows = computed(() => {
    const out = [];
    for (const s of (tx.value?.station_checklist || [])) {
        const reqs = s.requirements || [];
        if (!reqs.length) {
            out.push({
                uid: `${s.step.id}:empty`,
                station: s.step,
                definition: { id: `empty-${s.step.id}`, name: "No checklist items", description: null, code: "—" },
                pivot: { display_order: 0, is_required: false },
                checked: false,
                checked_at: null,
                checked_by: null,
                is_placeholder: true,
            });
            continue;
        }
        for (const r of reqs) {
            out.push({
                uid: `${s.step.id}:${r.definition.id}`,
                station: s.step,
                definition: r.definition,
                pivot: r.pivot,
                checked: r.checked,
                checked_at: r.checked_at,
                checked_by: r.checked_by,
                attachments: r.attachments || [],
                attachment_count: r.attachment_count ?? (r.attachments || []).length,
                is_placeholder: false,
            });
        }
    }
    return out;
});

const myRoleCodes = computed(() =>
    new Set((auth.user.value?.roles || []).map((r) => r.code)),
);

function rowRelevant(row) {
    if (isSuperadmin()) return true;
    if (Number(row.station?.id) === Number(tx.value?.current_step?.id)) return true;
    return (row.station?.roles || []).some((r) => myRoleCodes.value.has(r.code));
}

function rowProps({ item }) {
    return { class: rowRelevant(item) ? "" : "row-dim" };
}

function isCurrentRow(row) {
    return Number(row.station?.id) === Number(tx.value?.current_step?.id);
}

function stationOfficeLabel(station) {
    const office = station?.office;
    // Blank assignments resolve to the transaction's Originating Office.
    // The fallback only applies to legacy transactions that have no origin.
    return office?.name || office?.code || "User's Office";
}

function waitText(row) {
    const st = row.station || {};
    const who = (st.roles || []).map((r) => r.name || r.code).filter(Boolean).join(" / ");
    return `Waiting — handled at Station ${st.order_number} · ${st.name}${who ? ` (${who})` : ""}.`;
}

const receiving = ref(false);
const pendingReceipt = computed(
    () => tx.value?.pending_receipt || (tx.value?.runs || []).find((r) => !r.received_at) || null,
);

// Safety net: fail visibly when the transaction type itself is unfinished.
// Counts outgoing routes of the CURRENT step in the PINNED workflow version.
const outgoingRoutesCount = computed(() => {
    const cid = tx.value?.current_step?.id;
    if (cid == null) return 0;
    return (tx.value?.workflow_routes || []).filter((r) => Number(r.from_step_id) === Number(cid)).length;
});
const noOutgoingRoutes = computed(() => {
    if (!tx.value || isDone.value || showFinalize.value || showCompleteStep.value || pendingReceipt.value) return false;
    if (!Array.isArray(tx.value?.workflow_routes)) return false;
    return outgoingRoutesCount.value === 0;
});
const workflowsLink = computed(() => {
    const id = tx.value?.transaction_type?.id;
    return id ? `/admin/workflows?type=${id}` : '/admin/workflows';
});
// Roles allowed on the current step (from station checklist) — shown when
// routes exist but the viewer still has no actions (role mismatch).
const currentStepRoles = computed(() => {
    const entry = (tx.value?.station_checklist || []).find(
        (s) => String(s?.step?.id) === String(tx.value?.current_step?.id),
    );
    return (entry?.step?.roles || []).map((r) => r.name || r.code).filter(Boolean);
});

// Destination station of the pending receipt (current step, effective
// office already resolved by the API) for the "waiting at ..." caption.
const pendingReceiptStation = computed(() => {
    const entry = (tx.value?.station_checklist || []).find(
        (s) => String(s?.step?.id) === String(tx.value?.current_step?.id),
    );
    const office = entry?.step?.office?.name;
    const who = currentStepRoles.value.join(' / ');
    const base = office || 'the receiving office';
    return who ? `${base} (${who})` : base;
});

// Mirrors the server's receive gate (RoutingEngine::userCanWorkOnStep):
// superadmin, the effective office's office admin, or a role holder in
// that office. Blank assignments follow the Originating Office; only a
// legacy transaction with no origin keeps role-only access. Everyone else
// gets a 403, so don't offer it.
const canReceivePending = computed(() => {
    if (!pendingReceipt.value || !tx.value) return false;
    const u = auth.user.value;
    if (!u) return false;
    if (isSuperadmin()) return true;
    if (!canAct.value) return false;

    const entry = (tx.value?.station_checklist || []).find(
        (s) => String(s?.step?.id) === String(tx.value?.current_step?.id),
    );
    const step = entry?.step;
    if (!step) return false;

    const destOfficeId = step.office_id ?? null;
    const userOfficeId = u.office?.id ?? u.office_id ?? null;

    const stepRoleCodes = new Set((step.roles || []).map((r) => r.code));
    const hasRole = [...myRoleCodes.value].some((c) => stepRoleCodes.has(c));
    // Office admins still manage a role-less step at their own office.
    if (
        isOfficeAdmin.value
        && destOfficeId != null
        && Number(destOfficeId) === Number(userOfficeId)
        && stepRoleCodes.size === 0
    ) {
        return true;
    }
    if (!hasRole) return false;
    // No resolved office means a legacy transaction with no Originating
    // Office; keep its blank/end-user stations role-only.
    if (destOfficeId == null) return true;
    return userOfficeId != null && Number(destOfficeId) === Number(userOfficeId);
});

async function receiveStep() {
    receiving.value = true;
    executeError.value = "";
    // Snapshot the pending run before claiming: a backward arrival
    // (returns / jump-backs) auto-opens Proceed with its return reason
    // shown under the modal title. Forward receives just open Proceed.
    const pend = pendingReceipt.value;
    const fromOrd = Number(pend?.from_step?.order_number);
    const toOrd = Number(pend?.to_step?.order_number);
    const wasBackward = Number.isFinite(fromOrd) && Number.isFinite(toOrd) && fromOrd > toOrd;
    const retRemarks = (pend?.remarks || '').trim();
    try {
        const { tx: fresh, meta } = await receive(route.params.id);
        tx.value = fresh;
        availableActions.value = meta?.available_actions || [];
        visitedStepIds.value = meta?.visited_step_ids || [];
        // Drop stale selections from the previous station. On a backward
        // arrival, default to resending to the station that returned the
        // paper — not to the immediate forward route (the sender step).
        // That forward route stays available as an explicit choice.
        pruneSelectedRoute();
        const forwards = (availableActions.value || []).filter((a) => !a.is_return_route);
        const returningStepId = wasBackward ? Number(pend?.from_step?.id) : null;
        const resendTarget = returningStepId
            ? (jumpRouteOptions.value || []).find(
                (o) => o.is_forward && Number(o.to_step_id) === returningStepId,
            )
            : null;
        if (resendTarget) {
            // The returned paper's natural next move is back to the
            // returning station. Override any stale pre-receive pick.
            selectedRouteId.value = resendTarget.value;
        } else if (selectedRouteId.value == null && forwards.length === 1) {
            selectedRouteId.value = forwards[0].route_id;
        }
        // Claimed — let the user choose between Proceed and Resend. A
        // returned paper preselects Resend to the returner but does not
        // force the dialog open; a normal forward arrival still opens
        // Proceed directly.
        autoReturnInfo.value = (wasBackward && retRemarks)
            ? { remarks: retRemarks, sender: pend?.performed_by?.name || '', fromStep: pend?.from_step || null }
            : null;
        if (!resendTarget && (availableActions.value || []).length) openProceed();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        executeError.value = formatApiError(e, "Receive failed.");
    } finally {
        receiving.value = false;
    }
}

function hydrateForm() {
    const next = {};
    for (const row of tx.value?.current_step_fields ?? []) {
        const def = row.definition;
        const val = row.value;

        if (def.type === "multiselect")
            next[def.code] = Array.isArray(val) ? val : [];
        else if (def.type === "boolean") next[def.code] = !!val;
        else next[def.code] = val ?? null;
    }
    form.value = next;
}

// Transaction stations flattened depth-first so sub-steps (1.1…)
// read in hierarchy order instead of global order_number sort.
const flatStationItems = computed(() => {
    const list = tx.value?.workflow_steps || [];
    const byId = new Map(list.map((s) => [s.id, s]));
    const byParent = new Map();
    for (const s of list) {
        const key = s.parent_id ?? 0;
        if (!byParent.has(key)) byParent.set(key, []);
        byParent.get(key).push(s);
    }
    for (const arr of byParent.values()) {
        arr.sort((a, b) => (Number(a.order_number) || 0) - (Number(b.order_number) || 0));
    }
    const out = [];
    const walk = (key) => {
        for (const s of (byParent.get(key) || [])) {
            out.push(s);
            walk(s.id);
        }
    };
    walk(0);
    for (const s of list) {
        if (s.parent_id && !byId.has(s.parent_id) && !out.includes(s)) out.push(s);
    }
    return out;
});

const missingRequiredUploadLabels = computed(() => {
    if (isReturnSelected.value || isReturnMode.value) return [];
    return (tx.value?.current_step_requirements ?? [])
        .filter((r) => r?.pivot?.is_required || r?.pivot?.is_upload_required)
        .filter((r) => {
            const existing = (r.attachments || []).length;
            const staged = (stagedReqFileCount(r) || 0);
            return existing + staged === 0;
        })
        .map((r) => r.definition?.name)
        .filter(Boolean);
});

const missingRequiredTickLabels = computed(() => {
    if (isReturnSelected.value || isReturnMode.value) return [];
    // Every required requirement (tick-only AND upload rows like AR/Payroll)
    // must be ticked as physically verified; uploads are gated separately.
    return (tx.value?.current_step_requirements ?? [])
        .filter((r) => r?.pivot?.is_required)
        .filter((r) => !r.checked)
        .map((r) => r.definition?.name)
        .filter(Boolean);
});

const missingRequiredChecklistLabels = computed(() => {
    if (isReturnSelected.value || isReturnMode.value) return [];
    if (skipReview.value) return [];
    return (effectiveChecklist.value ?? [])
        .filter((c) => c.is_required && !c.checked)
        .map((c) => c.name)
        .filter(Boolean);
});

// Complete Step gating: required = predecessor ticked (prev_checked).
// Items the previous station left unticked stay optional here.
// Plus same required files + required data as Proceed so Complete
// cannot bypass uploads or station info.
const missingRequiredCompleteLabels = computed(() => {
    return (effectiveChecklist.value ?? [])
        .filter((c) => c.prev_checked && !c.checked)
        .map((c) => c.name)
        .filter(Boolean);
});
// Review-page checklist is the gate to the Requirements page. Return skips
// it (checklist is informational there), so its tabs stay unlocked.
const reviewChecklistBlockers = computed(() =>
    isCompleting.value ? missingRequiredCompleteLabels.value : missingRequiredChecklistLabels.value,
);
const requirementsTabBlocked = computed(() =>
    !isReturnMode.value && reviewChecklistBlockers.value.length > 0,
);
// Return only shows the destination picker on its details page. Review has
// no destination control; stations without a details page keep the picker on
// their only page.
const returnHasDetailsPage = computed(() =>
    (tx.value?.current_step_requirements || []).length > 0 ||
    (tx.value?.current_step_data || []).length > 0,
);
const completeBlocked = computed(() =>
    missingRequiredCompleteLabels.value.length > 0 ||
    missingRequiredUploadLabels.value.length > 0 ||
    missingRequiredTickLabels.value.length > 0 ||
    missingRequiredFields.value.length > 0 ||
    missingRequiredStepDataLabels.value.length > 0,
);
function completeBlockMessage() {
    const parts = [];
    if (missingRequiredUploadLabels.value.length) parts.push("Missing files: " + missingRequiredUploadLabels.value.join(", "));
    if (missingRequiredTickLabels.value.length) parts.push("Unticked required items: " + missingRequiredTickLabels.value.join(", "));
    if (missingRequiredCompleteLabels.value.length) parts.push("Required checklist items not completed: " + missingRequiredCompleteLabels.value.join(", "));
    if (missingRequiredFields.value.length) parts.push("Required station info missing: " + missingRequiredFields.value.join(", "));
    if (missingRequiredStepDataLabels.value.length) parts.push("Required step data missing: " + missingRequiredStepDataLabels.value.join(", "));
    return parts.join(" ");
}

// Instant staged-file counts from the open wizard (uploads persist server-side
// immediately; this is only for the pre-refresh badge on page 1).
function stagedReqFileCount(r) {
    return wizardRef.value?.getReqFiles?.(r.definition.id)?.length ?? 0;
}

// Required station-info fields still empty in the draft form. These fail
// server-side validation on Proceed (e.g. Request Title, Office Name,
// Amount), so warn and block Proceed until filled.
const missingRequiredFields = computed(() => {
    const out = [];
    for (const row of tx.value?.current_step_fields ?? []) {
        if (!row?.definition?.required) continue;
        const v = form.value?.[row.definition.code];
        const empty = v === null || v === undefined || v === "" ||
            (Array.isArray(v) && v.length === 0);
        if (empty) out.push(row.definition.name);
    }
    return out;
});

// Required step-data values (receipt number, etc.) still empty in the
// draft. These fail server-side validation on Proceed, so warn and block
// Proceed until filled. Skipped on returns, like the other wizard gates.
const missingRequiredStepDataLabels = computed(() => {
    if (isReturnSelected.value || isReturnMode.value) return [];
    const out = [];
    for (const row of tx.value?.current_step_data ?? []) {
        if (!row?.definition?.is_required) continue;
        const v = stepDataForm.value?.[row.definition.code];
        if (v === null || v === undefined || String(v).trim() === "") {
            out.push(row.definition.display_name || row.definition.code);
        }
    }
    return out;
});

// Title for the Check-modal station-info panel: required when the step
// has required fields, N/A when the station has no info fields at all.
const checkInfoTitle = computed(() => {
    if (!(tx.value?.current_step_fields || []).length) return "Station info (N/A)";
    if (missingRequiredFields.value.length) return "Station info (required)";
    return "Add station info (optional)";
});

async function load() {
    loading.value = true;
    error.value = "";
    try {
        const res = await getOne(route.params.id);
        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        returnReviewTicks.value = {};
        hydrateForm();
        hydrateStepDataForm();

        // Keep a valid selection across full reloads. Jump targets are
        // "jump:<stepId>" strings, so the old route-id-only check cleared
        // a selected Resend action even though it was still available.
        pruneSelectedRoute();
        // A returned paper has exactly one allowed destination: preselect
        // it so the action button is immediately usable after a reload.
        if (selectedRouteId.value == null && returnSourceStepId.value) {
            const onlyResend = jumpRouteOptions.value[0];
            if (onlyResend) selectedRouteId.value = onlyResend.value;
        }
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Failed to load transaction.";
    } finally {
        loading.value = false;
    }
}

function clearUnavailableTransaction(e) {
    if (![403, 404].includes(e?.response?.status)) return false;
    tx.value = null;
    availableActions.value = [];
    visitedStepIds.value = [];
    form.value = {};
    stepDataForm.value = {};
    proceedAttachments.value = [];
    checkAttachments.value = [];
    checkTarget.value = null;
    uncheckTarget.value = null;
    for (const dialog of [reassignmentOpen, remarksDialog, archiveDialogOpen, slipOpen, finalizeDialog, jumpDialog, checkDialog, uncheckDialog]) dialog.value = false;
    toast.error('This transaction is no longer available to you.');
    goBack();
    return true;
}

async function onOfficerReassigned() {
    await load();
    if (tx.value) toast.success('Officer reassigned.');
}

function openProceed() {
    isCompleting.value = false;
    jumpTarget.value = null;
    remarks.value = "";
    // Available-action returns (return routes and backward jumps alike)
    // open the same modal as the in-modal Return button: return mode.
    const returning = isReturnAction.value;
    // Additional files start empty on Return — only what the user adds
    // there is listed; forwards use their own default (see
    // proceedDefaultAttachments below).
    proceedAttachments.value = returning ? [] : proceedDefaultAttachments();
    attachmentName.value = "";
    executeError.value = "";
    wizardMode.value = returning ? 'return' : 'proceed';
    if (returning) {
        // Same staging as the in-modal Return: land on Requirements,
        // the checklist page is skipped.
        const hasReqPage = (tx.value?.current_step_requirements || []).length > 0
            || (tx.value?.current_step_data || []).length > 0;
        wizardStep.value = hasReqPage ? 2 : 1;
    } else {
        // Single-page mode (step 1 → step 2): everything happens on the
        // Requirements page (now page 2). Otherwise start on Review (page 1).
        wizardStep.value = skipReview.value ? 2 : 1;
    }
    wizardRef.value?.clearReqFiles?.();
    remarksDialog.value = true;
}

// Complete Step on the last station: checklist modal, then finalize.
// Checklist shows even with no outgoing routes; gating is prev_checked only.
function openComplete() {
    isCompleting.value = true;
    jumpTarget.value = null;
    remarks.value = "";
    proceedAttachments.value = [];
    attachmentName.value = "";
    executeError.value = "";
    error.value = "";
    wizardMode.value = 'proceed';
    // Checklist on page 1 when items exist; otherwise jump to page 2.
    const hasList = (effectiveChecklist.value || []).length > 0;
    wizardStep.value = (!hasList || isSingleStepProceed.value) ? 2 : 1;
    // Single-step (no requirements) with checklist: stay on Review page.
    if (hasList && isSingleStepProceed.value) wizardStep.value = 1;
    wizardRef.value?.clearReqFiles?.();
    remarksDialog.value = true;
}

// Move-level files on the current station, used to prefill the
// below-remarks "Additional files" list. Requirement files already show
// in their requirement sections above, so they are excluded here.
function currentStepAttachments() {
    const cur = Number(tx.value?.current_step?.id);
    return (tx.value?.attachments || [])
        .filter((a) => Number(a.workflow_step_id) === cur)
        .filter((a) => a.requirement_definition_id == null || Number(a.requirement_definition_id) === 0);
}

// Re-fetch tx without wiping staged station-info `form` (uploads and
// check/uncheck refresh the requirements list only).
async function refreshTxPreservingForm() {
    try {
        const res = await getOne(route.params.id);
        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        pruneSelectedRoute();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Failed to refresh transaction.";
    }
}

async function goWizardNext() {
    await refreshTxPreservingForm();
    wizardStep.value = 2;
}

async function onWizardToggle(req, checked) {
    if (!req?.definition?.id) return;
    if (checked && !req.checked) await checkRequirement(req.definition.id);
    else if (!checked && req.checked) await uncheckRequirement(req.definition.id);
}

async function onWizardChecklistToggle(item, checked) {
    if (!item?.id) return;
    if (String(item.id).startsWith('return-')) {
        returnReviewTicks.value = { ...(returnReviewTicks.value || {}), [item.id]: !!checked };
        return;
    }
    if (checked && !item.checked) await checkChecklistItem(item.id);
    else if (!checked && item.checked) await uncheckChecklistItem(item.id);
}

async function checkChecklistItem(itemId) {
    savingChecklist.value = true;
    savingChecklistItemId.value = itemId;
    error.value = "";
    try {
        const res = await api.post(
            `/api/transactions/${route.params.id}/checklist/${itemId}/check`,
        );
        tx.value = res.data.data ?? res.data;
        availableActions.value = res.data.meta?.available_actions ?? [];
        visitedStepIds.value = res.data.meta?.visited_step_ids ?? [];
        pruneSelectedRoute();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Checklist check failed.";
    } finally {
        savingChecklist.value = false;
        savingChecklistItemId.value = null;
    }
}

async function uncheckChecklistItem(itemId) {
    savingChecklist.value = true;
    savingChecklistItemId.value = itemId;
    error.value = "";
    try {
        const res = await api.delete(
            `/api/transactions/${route.params.id}/checklist/${itemId}/check`,
        );
        tx.value = res.data.data ?? res.data;
        availableActions.value = res.data.meta?.available_actions ?? [];
        visitedStepIds.value = res.data.meta?.visited_step_ids ?? [];
        pruneSelectedRoute();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Checklist uncheck failed.";
    } finally {
        savingChecklist.value = false;
        savingChecklistItemId.value = null;
    }
}

async function executeSelected() {
    saving.value = true;
    error.value = "";
    executeError.value = "";

    try {
        const payloadFields = { ...form.value };

        for (const row of tx.value?.current_step_fields ?? []) {
            const def = row.definition;

            if (
                def.type === "multiselect" &&
                !Array.isArray(payloadFields[def.code])
            ) {
                payloadFields[def.code] = [];
            }

            if (
                (def.type === "number" || def.type === "currency") &&
                payloadFields[def.code] !== null &&
                payloadFields[def.code] !== ""
            ) {
                payloadFields[def.code] = Number(payloadFields[def.code]);
            }

            if (def.type === "boolean") {
                payloadFields[def.code] = !!payloadFields[def.code];
            }
        }

        const res = await execute(route.params.id, {
            route_id: selectedRouteId.value,
            remarks: remarks.value || null,
            field_values: payloadFields,
            attachment_ids: (proceedAttachments.value || []).map((a) => a.id),
            step_data: { ...(stepDataForm.value || {}) },
        });

        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        remarksDialog.value = false;
        wizardStep.value = 1;
        proceedAttachments.value = [];
        attachmentName.value = "";
        returnReviewTicks.value = {};
        // New station, new outgoing routes — force a fresh selection so the
        // closed dropdown never shows the previous route's raw id.
        selectedRouteId.value = null;
        hydrateForm();
        hydrateStepDataForm();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        const msg = formatApiError(e, "Execute failed.");
        error.value = msg;
        executeError.value = msg;
    } finally {
        saving.value = false;
    }
}

async function confirmArchiveAction() {
    if (!tx.value || archiveSaving.value) return;

    const wasArchived = !!tx.value.is_archive;
    archiveSaving.value = true;
    error.value = "";

    try {
        if (wasArchived) await unarchive(tx.value.id);
        else await archive(tx.value.id);

        toast.success(wasArchived ? "Transaction unarchived." : "Transaction archived.");
        archiveDialogOpen.value = false;
        await load();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value =
            e?.response?.data?.message ||
            (wasArchived ? "Unarchive failed." : "Archive failed.");
    } finally {
        archiveSaving.value = false;
    }
}
// Complete Step on the last station. Validates required files + data
// like Proceed, then saves staged station info with finalize.
const jumpDialog = ref(false);
// Capture the destination when the resend dialog opens so a background
// refresh cannot silently switch the confirmed jump to another station.
const jumpTarget = ref(null);
async function finalizeTx() {
    if (saving.value) return;
    if (isCompleting.value && completeBlocked.value) {
        error.value = completeBlockMessage() || "Complete the required items first.";
        executeError.value = error.value;
        return;
    }
    saving.value = true;
    error.value = "";
    try {
        const payloadFields = { ...form.value };
        for (const row of tx.value?.current_step_fields ?? []) {
            const def = row.definition;
            if (def.type === "multiselect" && !Array.isArray(payloadFields[def.code])) {
                payloadFields[def.code] = [];
            }
            if ((def.type === "number" || def.type === "currency") && payloadFields[def.code] !== null && payloadFields[def.code] !== "") {
                payloadFields[def.code] = Number(payloadFields[def.code]);
            }
            if (def.type === "boolean") {
                payloadFields[def.code] = !!payloadFields[def.code];
            }
        }
        const res = await finalizeApi(route.params.id, {
            field_values: payloadFields,
            step_data: { ...(stepDataForm.value || {}) },
        });
        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        selectedRouteId.value = null;
        hydrateForm();
        hydrateStepDataForm();
        finalizeDialog.value = false;
        remarksDialog.value = false;
        isCompleting.value = false;
        wizardStep.value = 1;
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        const msg = formatApiError(e, "Finalize failed.");
        error.value = msg;
        executeError.value = msg;
    } finally {
        saving.value = false;
    }
}

function openJump() {
    if (!isJumpSelected.value) return;
    jumpTarget.value = selectedJumpOption.value ? { ...selectedJumpOption.value } : null;
    jumpDialog.value = true;
}

async function confirmJump(payload) {
    jumpDialog.value = false;
    await gotoStation(payload);
    if (!error.value) {
        remarksDialog.value = false;
        wizardMode.value = 'proceed';
        isCompleting.value = false;
        wizardStep.value = 1;
    }
}

// In-modal Return with a jump picked goes direct — no second dialog.
// Uses the reason + flag pills already entered in this modal.
async function returnViaJump() {
    if (!isJumpSelected.value || !jumpStepId.value || saving.value) return;
    jumpTarget.value = null;
    await gotoStation({ remarks: (remarks.value || '').trim() || null, flagged: [...(returnFlags.value || [])] });
    if (!error.value) {
        remarksDialog.value = false;
        wizardMode.value = 'proceed';
        isCompleting.value = false;
        wizardStep.value = 1;
    }
}

async function gotoStation(payload) {
    // Prefer the destination captured when the dialog opened. This keeps a
    // resend on the user's chosen done step even if a quiet refresh or a
    // selection change happens while the dialog is open.
    const targetStepId = Number(jumpTarget.value?.to_step_id ?? jumpStepId.value);
    if (!targetStepId || saving.value) return;
    saving.value = true;
    error.value = "";
    try {
        const remarks = typeof payload === "string" ? payload : payload?.remarks;
        const flagged = payload && typeof payload === "object" && Array.isArray(payload.flagged) ? payload.flagged : [];
        const attachmentTargets = payload && typeof payload === "object" && Array.isArray(payload.attachment_targets)
            ? payload.attachment_targets
            : [];
        const res = await gotoStationApi(route.params.id, {
            to_step_id: targetStepId,
            remarks: remarks || null,
            flagged_items: flagged,
            attachment_targets: attachmentTargets,
        });
        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        jumpTarget.value = null;
        selectedRouteId.value = null;
        hydrateForm();
        hydrateStepDataForm();
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = formatApiError(e, "Jump failed.");
    } finally {
        saving.value = false;
    }
}
// Proceed modal → "Return to Step N": the previous station's items were
// missing, so send it back there with remarks (goto, reason recorded).
async function returnForMissing({ toStepId, remarks }) {
    if (saving.value) return;
    saving.value = true;
    executeError.value = "";
    try {
        const res = await gotoStationApi(route.params.id, {
            to_step_id: toStepId,
            remarks,
            reason: "missing_requirements",
        });
        tx.value = res.tx;
        availableActions.value = res.meta?.available_actions ?? [];
        visitedStepIds.value = res.meta?.visited_step_ids ?? [];
        selectedRouteId.value = null;
        hydrateForm();
        remarksDialog.value = false;
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        executeError.value = formatApiError(e, "Return failed.");
    } finally {
        saving.value = false;
    }
}

async function checkRequirement(requirementId) {
    savingChecklist.value = true;
    savingRequirementId.value = requirementId;
    error.value = "";

    try {
        const res = await api.post(
            `/api/transactions/${route.params.id}/requirements/${requirementId}/check`,
        );

        tx.value = res.data.data ?? res.data;
        availableActions.value = res.data.meta?.available_actions ?? [];
        visitedStepIds.value = res.data.meta?.visited_step_ids ?? [];
        pruneSelectedRoute();
        // Keep staged (unsent) info: fields only persist on Proceed, so do
        // NOT rebuild the form from server values here — that would wipe
        // what was just typed in the Check modal.
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Checklist check failed.";
    } finally {
        savingChecklist.value = false;
        savingRequirementId.value = null;
    }
}

async function uncheckRequirement(requirementId) {
    savingChecklist.value = true;
    savingRequirementId.value = requirementId;
    error.value = "";

    try {
        const res = await api.delete(
            `/api/transactions/${route.params.id}/requirements/${requirementId}/check`,
        );

        tx.value = res.data.data ?? res.data;
        availableActions.value = res.data.meta?.available_actions ?? [];
        visitedStepIds.value = res.data.meta?.visited_step_ids ?? [];
        pruneSelectedRoute();
        // Same as check: preserve staged info, server has no newer values.
    } catch (e) {
        if (clearUnavailableTransaction(e)) return;
        error.value = e?.response?.data?.message || "Checklist uncheck failed.";
    } finally {
        savingChecklist.value = false;
        savingRequirementId.value = null;
    }
}

function isSuperadmin() {
    const u = auth.user.value;
    const roles = u?.roles || [];
    return roles.some((r) => r.code === "superadmin");
}

function canUncheck(item) {
    if (!item?.checked) return false;
    const me = auth.user.value?.id;
    const checkerId = item?.checked_by?.id;
    return isSuperadmin() || (me && checkerId && me === checkerId);
}

const forwardActions = computed(() =>
    // Normal Proceed stays available after a return so the user can choose
    // between continuing to the next step and resending to the returner.
    (availableActions.value || []).filter((a) => !a.is_return_route),
);
const returnActions = computed(() => {
    // Sending the paper elsewhere is not allowed while a return is pending.
    if (returnSourceStepId.value) return [];
    return (availableActions.value || []).filter((a) => !!a.is_return_route);
});

function labelForAction(a) {
    const name = a?.to_step?.name ?? `Step #${a.to_step_id ?? ""}`;
    const n = a?.to_step?.order_number;
    return n != null && n !== "" ? `${n}. ${name}` : `${name}`;
}

const unifiedRouteOptions = computed(() => [
    { value: '__clear', label: 'CANCEL', kind: 'clear', verb: 'Cancel', detail: '' },
    ...forwardActions.value.map((a) => {
        const n = a?.to_step?.order_number ?? a?.to_step_id;
        const name = a?.to_step?.name ?? labelForAction(a);
        const hasStep = n != null && n !== '';
        return {
            value: a.route_id,
            route_id: a.route_id,
            label: `Release → ${labelForAction(a)}`,
            kind: 'proceed',
            verb: hasStep ? `Release to Step ${n}` : 'Release',
            detail: hasStep ? String(name) : labelForAction(a),
        };
    }),
    ...returnActions.value.map((a) => {
        const n = a?.to_step?.order_number ?? a?.to_step_id;
        const name = a?.to_step?.name ?? labelForAction(a);
        const hasStep = n != null && n !== '';
        return {
            value: a.route_id,
            route_id: a.route_id,
            label: `Return → ${labelForAction(a)}`,
            kind: 'return',
            verb: hasStep ? `Return to Step ${n}` : 'Return',
            detail: hasStep ? String(name) : labelForAction(a),
        };
    }),
    ...jumpRouteOptions.value,
]);

// Jump targets: any visited step except the current one, ordered by
// step number. Behind = Return, ahead = quick Resend (e.g. 1 -> 3 after
// a 3 -> 1 return, remarks-only). Values are "jump:<stepId>" strings so
// they never collide with numeric route ids. Normal forward progress still
// goes step by step through the assigned routes. Recorded as Returned
// (backward) or Resent (forward) in history.
const jumpRouteOptions = computed(() => {
    // Locked until received — backend rejects jumps on pending receipt.
    if (pendingReceipt.value) return [];
    // Dynamic return-to-sender rule: the station that returned the paper
    // is the only allowed destination. No other visited step may be picked.
    const returnSourceId = returnSourceStepId.value;
    if (returnSourceId) {
        const source = (tx.value?.workflow_steps || []).find(
            (s) => Number(s.id) === returnSourceId,
        );
        if (!source) return [];
        return [{
            value: `jump:${source.id}`,
            to_step_id: source.id,
            to_number: source.order_number ?? source.id,
            is_jump: true,
            is_forward: true,
            label: `Resend to Step ${source.order_number} · ${source.name || source.code || ''}`.trim(),
            kind: 'resend',
            verb: `Resend to Step ${source.order_number}`,
            detail: source.name || source.code || '',
        }];
    }
    const visited = new Set((visitedStepIds.value || []).map((v) => Number(v)));
    const cur = Number(tx.value?.current_step?.id);
    const curOrder = Number(
        (tx.value?.workflow_steps || []).find((s) => Number(s.id) === cur)?.order_number ?? NaN,
    );
    // Forward targets already reachable via a normal Proceed route are
    // hidden here so the list never shows both "Proceed → 2" and
    // "Resend to Step 2" for the same step.
    const forwardDestIds = new Set(
        (forwardActions.value || [])
            .map((a) => Number(a?.to_step?.id ?? a?.to_step_id))
            .filter((v) => Number.isFinite(v)),
    );
    return (tx.value?.workflow_steps || [])
        .filter((s) => {
            const id = Number(s.id);
            if (!visited.has(id) || id === cur) return false;
            const forward = Number.isFinite(curOrder) && Number(s.order_number) > curOrder;
            if (forward && forwardDestIds.has(id)) return false;
            return true;
        })
        .sort((a, b) => (Number(a.order_number) || 0) - (Number(b.order_number) || 0))
        .map((s) => {
            const forward = Number.isFinite(curOrder) && Number(s.order_number) > curOrder;
            return {
                value: `jump:${s.id}`,
                to_step_id: s.id,
                to_number: s.order_number ?? s.id,
                is_jump: true,
                is_forward: forward,
                label: `${forward ? 'Resend to' : 'Return to'} Step ${s.order_number} · ${s.name || s.code || ''}`.trim(),
                kind: forward ? 'resend' : 'return',
                verb: `${forward ? 'Resend to' : 'Return to'} Step ${s.order_number}`,
                detail: s.name || s.code || '',
            };
        });
});

const selectedJumpOption = computed(() =>
    (jumpRouteOptions.value || []).find((o) => String(o.value) === String(selectedRouteId.value)) || null,
);

const jumpDestinationLabel = computed(() => {
    const s = (tx.value?.workflow_steps || []).find((x) => Number(x.id) === Number(jumpStepId.value));
    if (!s) return 'the selected step';
    return `Step ${s.order_number} · ${s.name || s.code || ''}`.trim();
});

const jumpCurrentLabel = computed(() => {
    const c = tx.value?.current_step;
    if (!c) return 'current step';
    const match = (tx.value?.workflow_steps || []).find((x) => Number(x.id) === Number(c.id));
    return `Step ${match?.order_number ?? ''} · ${c.name || c.code || ''}`.trim();
});

const selectedActionLabel = computed(() => {
    if (isJumpSelected.value) return selectedJumpOption.value?.label ?? "";
    const a = (availableActions.value || []).find((x) => x.route_id === selectedRouteId.value);
    return a ? labelForAction(a) : "";
});

const selectedAction = computed(() => {
    if (isJumpSelected.value) return null;
    return (availableActions.value || []).find(
        (x) => Number(x.route_id) === Number(selectedRouteId.value),
    );
});
const selectedStepNumber = computed(
    () => selectedAction.value?.to_step?.order_number ?? selectedAction.value?.to_step_id ?? "",
);
const isJumpForward = computed(() => !!selectedJumpOption.value?.is_forward);
// True for any backward move: return-route selection or backward jump.
// Drives the orange (warning) button styling on return actions.
const isReturnAction = computed(() => isReturnSelected.value || (isJumpSelected.value && !isJumpForward.value));
const isResendAction = computed(() => isJumpSelected.value && isJumpForward.value);
// In-modal Return picker: real return routes + visited previous stations
// (backward jumps). Excludes forward/resend so Return never offers Step 1
// when Step 2 is the nearer previous station.
const returnPickerOptions = computed(() => {
    const routes = (returnActions.value || []).map((a) => {
        const n = a?.to_step?.order_number ?? a?.to_step_id;
        const name = a?.to_step?.name ?? labelForAction(a);
        return {
            value: a.route_id,
            route_id: a.route_id,
            label: `Return to Step ${n} · ${name}`,
            kind: 'return',
            verb: `Return to Step ${n}`,
            detail: String(name),
        };
    });
    const jumps = (jumpRouteOptions.value || [])
        .filter((o) => !o.is_forward)
        .map((o) => ({ ...o, kind: 'return' }));
    return [...routes, ...jumps];
});
const returnSubmitDisabled = computed(() =>
    !selectedRouteId.value || !isReturnAction.value || !(remarks.value || '').trim() || missingRequiredFields.value.length > 0 || saving.value,
);
// Action-bar button keeps the verb only (destination is shown in the
// graphic above it): Proceed / Return / Resend.
const actionButtonLabel = computed(() => {
    if (!selectedRouteId.value) return "Release";
    if (isJumpSelected.value) return isJumpForward.value ? "Resend" : "Return";
    if (!selectedAction.value) return "Release";
    if (isReturnSelected.value) return "Return";
    return "Release";
});

// Proceed modal title: Proceeding to "stepname" (office code). Both the
// name and office come from the destination step's effective office
// (blank assignments resolve to the Originating Office).
function destStepForTitle() {
    if (isJumpSelected.value) {
        const s = (tx.value?.workflow_steps || []).find((x) => Number(x.id) === Number(jumpStepId.value));
        if (s) return s;
        return null;
    }
    const direct = selectedAction.value?.to_step;
    const routeId = Number(selectedRouteId.value);
    const route = (tx.value?.workflow_routes || []).find((r) => Number(r.id) === routeId);
    const toId = direct?.id ?? route?.to_step_id ?? selectedAction.value?.to_step_id;
    if (toId != null) {
        const s = (tx.value?.workflow_steps || []).find((x) => Number(x.id) === Number(toId));
        if (s) return { ...direct, ...s, office: s.office ?? direct?.office ?? null };
    }
    return direct ?? null;
}
// Jump confirmation header (Resend dialog shared with the Proceed shell).
const jumpDestinationName = computed(() => {
    const dest = isJumpSelected.value ? destStepForTitle() : null;
    return dest?.name || dest?.code || "";
});
const jumpDestinationOffice = computed(() => {
    const dest = isJumpSelected.value ? destStepForTitle() : null;
    return String(dest?.office?.code ?? dest?.office?.name ?? "").trim();
});
function proceedTitle(prefix) {
    const dest = destStepForTitle();
    const n = dest?.order_number ?? selectedStepNumber.value ?? "";
    const name = dest?.name || dest?.code || (n !== "" && n != null ? `Step ${n}` : "");
    if (!name) return "Release";
    // Show the destination station's effective office, not the current
    // station's. Legacy no-origin stations add no suffix.
    const office = String(dest?.office?.code ?? dest?.office?.name ?? "").trim();
    return office ? `${prefix} "${name}" (${office})` : `${prefix} "${name}"`;
}

// Single-line Release modal title: destination step name + office.
const proceedModalTitle = computed(() => {
    if (!selectedRouteId.value) return "Release";
    if (isJumpSelected.value) {
        if (!selectedJumpOption.value) return "Return";
        return proceedTitle(isJumpForward.value ? "Resend to" : "Return to");
    }
    if (!selectedAction.value) return "Release";
    if (isReturnSelected.value) return proceedTitle("Return to");
    return proceedTitle("Releasing to");
});

// ---- Redesigned modal shell -------------------------------------------
// Header prefix/title follow the active mode: Proceed, Return, Resend or
// Complete Step. The destination name/office are rendered separately so
// the station can be emphasized in the title.
const modalHeaderPrefix = computed(() => {
    if (isCompleting.value) return 'Completing step';
    if (isReturnMode.value || isReturnAction.value) return 'Returning to';
    if (isResendAction.value) return 'Resending to';
    return 'Releasing to';
});

const modalHeaderDestinationName = computed(() => {
    if (isCompleting.value) {
        const cur = tx.value?.current_step;
        return cur?.name || cur?.code || '';
    }
    const dest = destStepForTitle();
    return dest?.name || dest?.code || '';
});

const modalHeaderDestinationOffice = computed(() => {
    if (isCompleting.value) {
        const cur = tx.value?.current_step;
        return String(cur?.office?.code ?? cur?.office?.name ?? '').trim();
    }
    const dest = destStepForTitle();
    return String(dest?.office?.code ?? dest?.office?.name ?? '').trim();
});

// Readiness chips mirror the gating of the old action row for the current
// mode. The footer dedupes labels; clicking one scrolls to that item.
const modalTasks = computed(() => {
    // Review page tasks carry page 1; Requirements tasks carry page 2. The
    // footer flips the wizard when the target page has not rendered yet
    // (Vuetify lazy windows), then scrolls to the item.
    if (isCompleting.value) {
        return [
            ...missingRequiredCompleteLabels.value.map((label) => ({
                label, page: 1, kind: 'check',
            })),
            ...missingRequiredTickLabels.value.map((label) => ({
                label, page: 2, kind: 'tick',
            })),
            ...missingRequiredUploadLabels.value.map((label) => ({
                label, page: 2, kind: 'upload',
            })),
            ...[
                ...missingRequiredFields.value,
                ...missingRequiredStepDataLabels.value,
            ].map((label) => ({ label, page: 2, kind: 'field' })),
        ];
    }
    if (isReturnMode.value || isReturnAction.value) {
        const out = [];
        if (!selectedRouteId.value) out.push({ label: 'Return destination' });
        if (!String(remarks.value || '').trim()) out.push({ label: 'Return reason' });
        out.push(...missingRequiredFields.value.map((label) => ({ label, kind: 'field' })));
        return out;
    }
    const out = [];
    if (!selectedRouteId.value) out.push({ label: 'Destination' });
    out.push(...missingRequiredChecklistLabels.value.map((label) => ({
        label, page: 1, kind: 'check',
    })));
    out.push(...missingRequiredTickLabels.value.map((label) => ({
        label, page: 2, kind: 'tick',
    })));
    out.push(...missingRequiredUploadLabels.value.map((label) => ({
        label, page: 2, kind: 'upload',
    })));
    out.push(
        ...[
            ...missingRequiredFields.value,
            ...missingRequiredStepDataLabels.value,
        ].map((label) => ({ label, page: 2, kind: 'field' })),
    );
    return out;
});

const modalPrimaryLabel = computed(() => {
    if (isCompleting.value) return 'Complete Step';
    if (isReturnMode.value || isReturnAction.value) return 'Return';
    if (isResendAction.value) return 'Resend';
    return 'Release';
});

const modalPrimaryTone = computed(() => {
    if (isCompleting.value) return 'success';
    if (isReturnMode.value || isReturnAction.value) return 'warn';
    if (isResendAction.value) return 'resend';
    return '';
});

const modalPrimaryDisabled = computed(() => {
    if (isCompleting.value) return completeBlocked.value;
    if (isReturnMode.value || isReturnAction.value) return returnSubmitDisabled.value;
    return (
        !selectedRouteId.value ||
        (!isReturnSelected.value && (
            missingRequiredUploadLabels.value.length > 0 ||
            missingRequiredTickLabels.value.length > 0 ||
            missingRequiredChecklistLabels.value.length > 0
        )) ||
        missingRequiredFields.value.length > 0 ||
        missingRequiredStepDataLabels.value.length > 0
    );
});

const showModalPrimary = computed(() => {
    if (isCompleting.value) return wizardStep.value === 2 || isSingleStepProceed.value;
    if (isReturnMode.value) return true;
    if (isReturnAction.value && wizardStep.value === 1 && !isSingleStepProceed.value && !skipReview.value) return true;
    // No requirements: the Review page doubles as the single-page form, so
    // the primary action must stay available there even after step 1.
    return wizardStep.value === 2 || skipReview.value || isSingleStepProceed.value;
});

const showModalBack = computed(() => {
    if (wizardStep.value !== 2 || isSingleStepProceed.value) return false;
    // Complete Step always keeps the Review → Requirements back path, even
    // when the station is step 1 (skipReview would otherwise hide it).
    if (isCompleting.value) return true;
    return !skipReview.value;
});

const showModalNext = computed(() => {
    if (isReturnMode.value) return false;
    if (wizardStep.value !== 1 || isSingleStepProceed.value) return false;
    // Complete Step at step 1 still needs Next when a checklist page exists.
    if (isCompleting.value) return true;
    return !skipReview.value && !isReturnAction.value;
});

// Preserve the old split between page-1 Return (jump confirmation first)
// and the in-modal Return page (jump executes directly).
function onModalPrimary() {
    if (isCompleting.value) {
        finalizeTx();
        return;
    }
    if (isReturnMode.value) {
        isJumpSelected.value ? returnViaJump() : executeSelected();
        return;
    }
    if (isReturnAction.value && wizardStep.value === 1 && !isSingleStepProceed.value && !skipReview.value) {
        isJumpSelected.value ? openJump() : executeSelected();
        return;
    }
    executeSelected();
}

// Check/Uncheck modals. Info fields bind the same page `form` object, so
// anything typed in the Check modal is staged locally and only saved
// together with Proceed (the check endpoint takes no field payload).
const checkDialog = ref(false);
const uncheckDialog = ref(false);
const checkTarget = ref(null);
const uncheckTarget = ref(null);

function openCheck(item) {
    checkTarget.value = item;
    checkAttachments.value = [];
    checkDialog.value = true;
}

function openUncheck(item) {
    uncheckTarget.value = item;
    uncheckDialog.value = true;
}

async function confirmCheck() {
    if (!checkTarget.value) return;
    checkDialog.value = false;
    await checkRequirement(checkTarget.value.definition.id);
    checkAttachments.value = [];
}

async function confirmUncheck() {
    if (!uncheckTarget.value) return;
    uncheckDialog.value = false;
    await uncheckRequirement(uncheckTarget.value.definition.id);
}

function displayValue(v) {
    if (v === null || v === undefined || v === "") return "N/A";
    if (typeof v === "object") {
        try { return JSON.stringify(v); } catch { return String(v); }
    }
    return String(v);
}

// Prune a superadmin-deleted attachment from every local list so the UI
// stays in sync without a full reload (which would wipe staged form input).
function removeAttachment(id) {
    wizardRef.value?.removeReqFile?.(id);
    proceedAttachments.value = (proceedAttachments.value || []).filter((a) => a.id !== id);
    checkAttachments.value = (checkAttachments.value || []).filter((a) => a.id !== id);
    if (tx.value?.attachments) tx.value.attachments = tx.value.attachments.filter((a) => a.id !== id);
    for (const s of (tx.value?.station_checklist || [])) {
        if (s.attachments) s.attachments = s.attachments.filter((a) => a.id !== id);
        for (const r of (s.requirements || [])) {
            if (r.attachments) {
                r.attachments = r.attachments.filter((a) => a.id !== id);
                r.attachment_count = r.attachments.length;
            }
        }
    }
    for (const r of (tx.value?.current_step_requirements || [])) {
        if (r.attachments) {
            r.attachments = r.attachments.filter((a) => a.id !== id);
            r.attachment_count = r.attachments.length;
        }
    }
    for (const run of (tx.value?.runs || [])) {
        if (run.attachments) run.attachments = run.attachments.filter((a) => a.id !== id);
    }
}

let detailPollTimer = null;
let detailStopped = false;
// Quiet smart poll: keep pending/working values current without a manual
// refresh. One minute balances responsiveness against server load.
async function pollDetail() {
    if (detailStopped) return;
    if (!document.hidden && navigator.onLine && tx.value && !loading.value && !saving.value && !savingChecklist.value) await refreshTxPreservingForm();
    if (!detailStopped) detailPollTimer = setTimeout(pollDetail, 60000);
}
onMounted(() => {
    // The history pane has its own scrollbar; hide the document-level one so
    // the page shows a single scrollbar. Wheel/trackpad scrolling still works.
    document.documentElement.classList.add('hide-page-scroll');
    load();
    detailPollTimer = setTimeout(pollDetail, 60000);
});
onUnmounted(() => {
    document.documentElement.classList.remove('hide-page-scroll');
    detailStopped = true;
    clearTimeout(detailPollTimer);
    clearTimeout(copiedTimer);
});
</script>

<style scoped>
/* The global brand gradient paints filled primary buttons dark. The
   action-bar Proceed button is the blue primary action beside the picker,
   so override the gradient locally (Return/Resend use their own colours). */
.action-proceed-btn {
    --tms-grad: linear-gradient(
        rgb(var(--v-theme-primary)),
        rgb(var(--v-theme-primary))
    );
}

.row-dim {
    opacity: 0.55;
}

/* ---------- Transaction header (reference design) ---------- */
.tx-header {
    --tx-panel: #fff;
    --tx-ink: #14213d;
    --tx-muted: #5b6780;
    --tx-line: #d5dbe8;
    --tx-field: #f4f6fb;
    --tx-hover: #f3f6fc;
    --tx-blue: #1d3fae;
    --tx-blue-bg: #e8eeff;
    --tx-amber: #9a5b00;
    --tx-amber-bg: #fff4dc;
    --tx-amber-line: #f2c765;
    --tx-ok: #1b7a3d;
    --tx-ring: rgba(29, 63, 174, 0.28);
    background: var(--tx-panel);
    color: var(--tx-ink);
    border: 1px solid var(--tx-line);
    border-bottom: 3px solid var(--tx-blue);
    box-shadow: 0 10px 30px -18px rgba(20, 33, 61, 0.3);
    font-variant-numeric: tabular-nums;
}

html.dark .tx-header {
    --tx-panel: #161e36;
    --tx-ink: #eef2fb;
    --tx-muted: #9aa7c4;
    --tx-line: #2b3558;
    --tx-field: #1c2645;
    --tx-hover: #1d2745;
    --tx-blue: #6f8cff;
    --tx-blue-bg: #25306a;
    --tx-amber: #ffbf47;
    --tx-amber-bg: #3d2d0e;
    --tx-amber-line: #6b4f17;
    --tx-ok: #3fbf6f;
    --tx-ring: rgba(138, 161, 255, 0.38);
    box-shadow: 0 10px 30px -18px rgba(0, 0, 0, 0.5);
}

.tx-top {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px;
    padding: 12px 24px;
}

.tx-icon {
    width: 44px;
    height: 44px;
    background: var(--tx-blue);
    color: #fff;
    display: grid;
    place-items: center;
    flex: none;
}

.tx-title-wrap {
    min-width: 0;
    flex: 1;
}

.tx-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    flex: 0 1 auto;
    min-width: 0;
    max-width: 100%;
    margin-left: auto;
}

.tx-meta {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.tx-kicker {
    font-size: var(--tms-text-xs);
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: var(--tx-muted);
}

.tx-type {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    max-width: 100%;
    background: var(--tx-blue-bg);
    color: var(--tx-blue);
    padding: 2px 10px 2px 8px;
    font-size: 12.5px;
    font-weight: 700;
}

.tx-type .v-icon {
    color: inherit;
    flex: none;
}

.tx-type-name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.tx-main {
    display: flex;
    align-items: center;
    gap: 4px 14px;
    flex-wrap: wrap;
    margin-top: 3px;
}

.tx-name {
    margin: 0;
    min-width: 0;
    max-width: 100%;
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.01em;
    line-height: 1.3;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.tx-codebox {
    display: inline-flex;
    align-items: stretch;
    border: 1.5px solid var(--tx-line);
    background: var(--tx-field);
    flex: none;
    max-width: 100%;
}

.tx-code {
    display: flex;
    align-items: center;
    padding: 0 10px;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 12.5px;
    font-weight: 700;
    letter-spacing: 0.03em;
    color: var(--tx-muted);
}

.tx-copy,
.tx-back,
.tx-archive {
    font: inherit;
    color: inherit;
    cursor: pointer;
}

.tx-copy {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 10px;
    border: 0;
    border-left: 1.5px solid var(--tx-line);
    background: var(--tx-panel);
    color: var(--tx-muted);
    font-size: 12px;
    font-weight: 700;
}

.tx-copy:hover {
    background: var(--tx-hover);
    color: var(--tx-ink);
}

.tx-copy.is-done {
    color: var(--tx-ok);
}

.tx-copy .v-icon {
    color: inherit;
}

.tx-back {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 40px;
    padding: 0 16px;
    border: 1.5px solid var(--tx-line);
    background: var(--tx-panel);
    color: var(--tx-ink);
    font-size: 14px;
    font-weight: 700;
    flex: none;
}

.tx-back:hover {
    background: var(--tx-hover);
}

.tx-back .v-icon {
    color: inherit;
}

.tx-archive {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 40px;
    padding: 0 16px;
    border: 1.5px solid var(--tx-amber-line);
    background: var(--tx-amber-bg);
    color: var(--tx-amber);
    font-size: 14px;
    font-weight: 700;
    flex: none;
}

.tx-archive:hover {
    filter: brightness(0.97);
}

.tx-archive .v-icon {
    color: inherit;
}

.tx-archive.is-unarchive {
    border-color: rgba(var(--v-theme-primary), 0.45);
    background: var(--tx-blue-bg);
    color: var(--tx-blue);
}

html.dark .tx-archive:hover {
    filter: brightness(1.08);
}

.tx-header button:focus-visible {
    outline: 3px solid var(--tx-ring);
    outline-offset: 2px;
}

.tx-error {
    padding: 0 24px 16px;
}

@media (max-width: 640px) {
    .tx-top {
        padding: 12px 14px;
        gap: 12px;
    }
    .tx-name {
        flex-basis: 100%;
        font-size: 18px;
    }
    .tx-back span {
        display: none;
    }
    .tx-archive span {
        display: none;
    }
    .tx-back,
    .tx-archive {
        padding: 0 11px;
    }
    .tx-error {
        padding: 0 14px 14px;
    }
}
</style>
