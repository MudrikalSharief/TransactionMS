<template>
  <div>
    <LoadingVeil :show="loading || entering" label="transactions" :icon="isArchive ? 'mdi-archive-outline' : 'mdi-swap-horizontal'" />
    <v-card rounded="0" elevation="0" class="tl-page mb-4">
      <header class="tl-hd">
        <div class="tl-badge" aria-hidden="true">
          <v-icon size="26">{{ isArchive ? 'mdi-archive-outline' : 'mdi-swap-horizontal' }}</v-icon>
        </div>
        <div class="tl-hd-main">
          <h1 class="tl-title">{{ isArchive ? 'Archive' : 'Transactions' }}</h1>
          <p class="tl-sub">
            <template v-if="isArchive">
              Archived transactions are kept here for reference. Nothing on this
              page has been deleted.
            </template>
            <template v-else>
              The transactions moving through your offices, and where each one
              is in its workflow.
            </template>
          </p>
        </div>
        <div class="tl-tools">
          <v-menu location="bottom end">
            <template #activator="{ props: menuProps }">
              <button v-bind="menuProps" type="button" class="tl-export" :disabled="!!exporting || !meta.total" :aria-label="exporting ? 'Exporting transactions' : 'Export transactions'">
                <v-icon size="18">mdi-download</v-icon>
                {{ exporting ? 'Exporting…' : 'Export' }}
              </button>
            </template>
            <v-list density="compact">
              <v-list-item title="Excel (.xlsx)" prepend-icon="mdi-microsoft-excel" @click="exportAs('excel')" />
              <v-list-item title="PDF (.pdf)" prepend-icon="mdi-file-pdf-box" @click="exportAs('pdf')" />
            </v-list>
          </v-menu>
          <div class="tl-search" role="search">
            <v-icon class="tl-search-icon" size="19">mdi-magnify</v-icon>
            <input
              v-model="search"
              type="search"
              class="tl-search-input"
              placeholder="Search reference or title"
              aria-label="Search transactions"
              autocomplete="off"
            />
            <button
              v-if="search"
              type="button"
              class="tl-clear"
              aria-label="Clear search"
              @click="clearSearch"
            >
              <v-icon size="16">mdi-close</v-icon>
            </button>
          </div>
          <button
            v-if="hasFilters"
            type="button"
            class="tl-clear-filters"
            aria-label="Clear filters"
            title="Clear filters"
            @click="clearFilters"
          >
            <v-icon size="16">mdi-close</v-icon>
            <span class="tl-clear-filters-label">Clear filters</span>
          </button>
          <button
            v-if="canManage && !isArchive"
            type="button"
            class="tl-add"
            aria-label="New transaction"
            @click="openCreate"
          >
            <v-icon size="18">mdi-plus</v-icon>
            <span class="tl-add-label">New transaction</span>
          </button>
        </div>
      </header>

      <v-alert
        v-if="error"
        type="error"
        variant="tonal"
        rounded="0"
        class="tl-alert"
      >
        {{ error }}
      </v-alert>

      <div ref="tableWrap" class="tl-wrap">
        <v-data-table
          v-show="!loading"
          v-model="selected"
          :headers="headers"
          :items="filtered"
          :loading="loading"
          item-value="id"
          show-select
          select-strategy="page"
          :items-per-page="8"
          :sort-by="[{ key: 'created_at', order: 'desc' }]"
          v-model:page="tablePage"
          :hide-default-footer="true"
          hover
          class="tl-table"
          @click:row="openRow"
        >
          <template v-slot:[`header.type`]="{ column }">
            <v-menu
              v-model="typeMenuOpen"
              location="bottom start"
              :close-on-content-click="false"
            >
              <template #activator="{ props }">
                <button
                  v-bind="props"
                  type="button"
                  class="tl-th-filter"
                  :class="{ 'is-active': !!filterType }"
                  :title="
                    filterType
                      ? 'Filtered by transaction type'
                      : 'Filter by transaction type'
                  "
                  @click.stop
                >
                  <span>{{ column.title }}</span>
                  <v-icon size="16">{{
                    filterType ? 'mdi-filter' : 'mdi-filter-outline'
                  }}</v-icon>
                </button>
              </template>
              <v-card
                rounded="0"
                style="min-width: 260px; max-width: 340px; max-height: 340px; overflow-y: auto"
              >
                <div
                  style="
                    position: sticky;
                    top: 0;
                    z-index: 1;
                    padding: 8px;
                    background: rgb(var(--v-theme-surface));
                  "
                >
                  <v-text-field
                    v-model="typeFilterSearch"
                    placeholder="Search transaction type"
                    prepend-inner-icon="mdi-magnify"
                    variant="outlined"
                    density="compact"
                    hide-details
                    clearable
                    autofocus
                  />
                </div>
                <v-list density="compact" class="py-1">
                  <v-list-subheader>Transaction Type</v-list-subheader>
                  <v-list-item
                    :active="!filterType"
                    @click="setTypeFilter(null)"
                  >
                    <v-list-item-title>All types</v-list-item-title>
                    <template #append>
                      <v-icon v-if="!filterType" size="18">mdi-check</v-icon>
                    </template>
                  </v-list-item>
                  <v-list-item
                    v-for="t in filteredTypeOptions"
                    :key="t.id"
                    :active="filterType === t.id"
                    @click="setTypeFilter(t.id)"
                  >
                    <v-list-item-title>{{ t.name }}</v-list-item-title>
                    <template #append>
                      <v-icon v-if="filterType === t.id" size="18"
                        >mdi-check</v-icon
                      >
                    </template>
                  </v-list-item>
                  <v-list-item
                    v-if="!filteredTypeOptions.length"
                    disabled
                  >
                    <v-list-item-title>No transaction types found</v-list-item-title>
                  </v-list-item>
                </v-list>
              </v-card>
            </v-menu>
          </template>

          <template v-slot:[`header.office`]="{ column }">
            <v-menu
              v-model="officeMenuOpen"
              location="bottom start"
              :close-on-content-click="false"
            >
              <template #activator="{ props }">
                <button
                  v-bind="props"
                  type="button"
                  class="tl-th-filter tl-th-office"
                  :class="{ 'is-active': !!filterOffice }"
                  :title="
                    filterOffice
                      ? 'Filtered by originating office'
                      : 'Filter by originating office'
                  "
                  @click.stop
                >
                  <span>{{ column.title }}</span>
                  <v-icon size="16">{{
                    filterOffice ? 'mdi-filter' : 'mdi-filter-outline'
                  }}</v-icon>
                </button>
              </template>
              <v-card
                rounded="0"
                style="min-width: 260px; max-width: 340px; max-height: 340px; overflow-y: auto"
              >
                <div
                  style="
                    position: sticky;
                    top: 0;
                    z-index: 1;
                    padding: 8px;
                    background: rgb(var(--v-theme-surface));
                  "
                >
                  <v-text-field
                    v-model="officeFilterSearch"
                    placeholder="Search office"
                    prepend-inner-icon="mdi-magnify"
                    variant="outlined"
                    density="compact"
                    hide-details
                    clearable
                    autofocus
                  />
                </div>
                <v-list density="compact" class="py-1">
                  <v-list-subheader>Originating Office</v-list-subheader>
                  <v-list-item
                    :active="!filterOffice"
                    @click="setOfficeFilter(null)"
                  >
                    <v-list-item-title>All offices</v-list-item-title>
                    <template #append>
                      <v-icon v-if="!filterOffice" size="18"
                        >mdi-check</v-icon
                      >
                    </template>
                  </v-list-item>
                  <v-list-item
                    v-for="o in filteredOfficeOptions"
                    :key="o.id"
                    :active="filterOffice === o.id"
                    @click="setOfficeFilter(o.id)"
                  >
                    <template #prepend>
                      <span :style="officeAvatarStyle()">
                        <img
                          v-if="o.icon"
                          :src="o.icon"
                          :alt="`${o.office?.name || 'Office'} icon`"
                          decoding="async"
                          style="
                            display: block;
                            width: 100%;
                            height: 100%;
                            object-fit: cover;
                          "
                        />
                        <span v-else>{{ initialsOf(o.office) }}</span>
                      </span>
                    </template>
                    <v-list-item-title>{{ o.label }}</v-list-item-title>
                    <template #append>
                      <v-icon v-if="filterOffice === o.id" size="18"
                        >mdi-check</v-icon
                      >
                    </template>
                  </v-list-item>
                  <v-list-item
                    v-if="!filteredOfficeOptions.length"
                    disabled
                  >
                    <v-list-item-title>No offices found</v-list-item-title>
                  </v-list-item>
                </v-list>
              </v-card>
            </v-menu>
          </template>

          <template v-slot:[`header.created_at`]="{ column }">
            <v-menu
              v-model="dateMenuOpen"
              location="bottom start"
              :close-on-content-click="false"
            >
              <template #activator="{ props }">
                <button
                  v-bind="props"
                  type="button"
                  class="tl-th-filter"
                  :class="{ 'is-active': !!(dateFrom || dateTo) }"
                  :title="
                    dateFrom || dateTo
                      ? 'Filtered by created date'
                      : 'Filter by created date'
                  "
                  @click.stop
                >
                  <span>{{ column.title }}</span>
                  <v-icon size="16">{{
                    dateFrom || dateTo
                      ? 'mdi-filter'
                      : 'mdi-filter-outline'
                  }}</v-icon>
                </button>
              </template>
              <v-card
                rounded="0"
                style="min-width: min(300px, calc(100vw - 24px))"
              >
                <div style="padding: 12px">
                  <div
                    style="
                      margin-bottom: 8px;
                      color: rgb(var(--v-theme-secondary));
                      font-size: var(--tms-text-xs);
                      font-weight: 800;
                      letter-spacing: 0.08em;
                      text-transform: uppercase;
                    "
                  >
                    Created date
                  </div>
                  <v-text-field
                    v-model="dateFromDraft"
                    type="date"
                    label="From"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-2"
                    :max="dateToDraft || undefined"
                  />
                  <v-text-field
                    v-model="dateToDraft"
                    type="date"
                    label="To"
                    variant="outlined"
                    density="compact"
                    hide-details
                    class="mb-3"
                    :min="dateFromDraft || undefined"
                  />
                  <div class="d-flex justify-end ga-2">
                    <v-btn
                      variant="text"
                      size="small"
                      @click="clearDateFilter"
                      >Clear</v-btn
                    >
                    <v-btn
                      color="primary"
                      variant="flat"
                      rounded="0"
                      size="small"
                      @click="applyDateFilter"
                      >Apply</v-btn
                    >
                  </div>
                </div>
              </v-card>
            </v-menu>
          </template>

          <template v-slot:[`item.reference_number`]="{ item }">
            <v-chip color="primary" variant="tonal" rounded="0" size="small" class="font-weight-bold">
              {{ item.reference_number || `#${item.id}` }}
            </v-chip>
          </template>

          <template v-slot:[`item.title`]="{ item }">
            <span class="tl-name" :title="item.title || ''">{{ item.title || 'N/A' }}</span>
          </template>

          <template v-slot:[`item.type`]="{ item }">
            <v-chip color="info" variant="tonal" rounded="0" size="small" class="tx-chip" :title="item.transaction_type?.name || item.transaction_type_name || ''">
              <span class="tx-chip-text">{{ item.transaction_type?.name || item.transaction_type_name || 'N/A' }}</span>
            </v-chip>
          </template>

          <template v-slot:[`item.office`]="{ item }">
            <div class="tl-office-cell">
              <span
                v-if="item.office?.name || item.office?.code"
                v-tooltip="item.office?.name || item.office?.code || ''"
                class="tl-office-chip"
                :title="item.office?.name || item.office?.code || ''"
              >
                <img
                  v-if="officeIcon(item.office)"
                  class="tl-office-icon"
                  :src="officeIcon(item.office)"
                  :alt="`${item.office?.name || 'Office'} icon`"
                  width="22"
                  height="22"
                  decoding="async"
                />
                <span
                  v-else
                  class="tl-office-icon-ph"
                  aria-label="No office icon"
                >
                  ?
                </span>
                <span class="tl-office-code">{{
                  item.office?.code || item.office?.name
                }}</span>
              </span>
              <span v-else class="tl-dash">—</span>
            </div>
          </template>

          <template v-slot:[`item.current_step`]="{ item }">
            <v-menu open-on-hover location="end" open-delay="250">
              <template #activator="{ props }">
                <v-chip
                  :color="stepColor(item.current_step)"
                  variant="tonal"
                  rounded="0"
                  size="small"
                  class="tx-chip"
                  :title="item.current_step?.name || item.current_step?.code || ''"
                  v-bind="props"
                >
                  <v-icon start size="small">{{ stepIcon(item.current_step) }}</v-icon>
                  <span class="tx-chip-text">{{ item.current_step?.name || item.current_step?.code || 'Unassigned' }}</span>
                </v-chip>
                <v-chip
                  v-if="item.is_done"
                  color="success"
                  variant="flat"
                  rounded="0"
                  size="small"
                  class="ml-1"
                >
                  <v-icon start size="small">mdi-flag-checkered</v-icon>
                  Done
                </v-chip>
                <v-chip
                  v-if="item.is_archive"
                  color="grey-darken-2"
                  variant="flat"
                  rounded="0"
                  size="small"
                  class="ml-1"
                >
                  <v-icon start size="small">mdi-archive-outline</v-icon>
                  Archived
                </v-chip>
              </template>
              <StepProgress
                :steps="item.workflow_steps"
                :current-step-id="item.current_step?.id"
                :current-step-code="item.current_step?.code"
                :title="item.current_step?.name || item.current_step?.code || 'Unassigned'"
              />
            </v-menu>
          </template>

          <template v-slot:[`item.created_at`]="{ item }">
            <div class="tl-date">{{ fmtDate(item.created_at) }}</div>
          </template>

          <template v-slot:[`header.is_private`]="{ column }">
            <v-menu
              v-model="accessMenuOpen"
              location="bottom end"
              :close-on-content-click="false"
            >
              <template #activator="{ props }">
                <button
                  v-bind="props"
                  type="button"
                  class="tl-th-filter"
                  :class="{ 'is-active': !!filterAccess }"
                  :title="filterAccess ? 'Filtered by access' : 'Filter by access'"
                  @click.stop
                >
                  <span>{{ column.title }}</span>
                  <v-icon size="16">{{
                    filterAccess ? 'mdi-filter' : 'mdi-filter-outline'
                  }}</v-icon>
                </button>
              </template>
              <v-card rounded="0" style="min-width: 240px">
                <v-list density="compact" class="py-1">
                  <v-list-subheader>Access</v-list-subheader>
                  <v-list-item
                    v-for="opt in ACCESS_OPTIONS"
                    :key="opt.title"
                    :active="filterAccess === opt.value"
                    @click="setAccessFilter(opt.value)"
                  >
                    <v-list-item-title>{{ opt.title }}</v-list-item-title>
                    <v-list-item-subtitle v-if="opt.hint">{{ opt.hint }}</v-list-item-subtitle>
                    <template #append>
                      <v-icon v-if="filterAccess === opt.value" size="18">mdi-check</v-icon>
                    </template>
                  </v-list-item>
                </v-list>
              </v-card>
            </v-menu>
          </template>

          <!-- Access: is_private true = PRIVATE (hidden from viewers), false =
               PUBLIC (viewers can find and open it on Track). The switch
               shows "Public" as ON. -->
          <template v-slot:[`item.is_private`]="{ item }">
            <div class="tl-private" @click.stop>
              <button
                type="button"
                class="tl-switch"
                :class="{ 'is-on': !item.is_private }"
                role="switch"
                :aria-checked="!item.is_private ? 'true' : 'false'"
                :aria-label="`Make ${item.reference_number || 'transaction'} ${item.is_private ? 'public (viewers can find it on Track)' : 'private (hidden from viewers)'}`"
                :title="item.is_private ? 'Private: hidden from viewers. Click to make it public.' : 'Public: viewers can find and open it on Track. Click to make it private.'"
                :disabled="privacySavingId === item.id"
                @click="togglePrivacy(item, !item.is_private)"
              >
                <span class="tl-switch-track" aria-hidden="true">
                  <span class="tl-switch-thumb" />
                </span>
                <span class="tl-switch-label">{{ item.is_private ? 'Private' : 'Public' }}</span>
              </button>
            </div>
          </template>

          <template v-slot:[`item.actions`]="{ item }">
            <div class="d-flex align-center justify-end ga-2">
              <v-btn
                v-if="isArchive"
                icon="mdi-restore"
                size="small"
                variant="text"
                color="primary"
                class="tl-unarchive-btn"
                aria-label="Unarchive transaction"
                v-tooltip="'Unarchive transaction'"
                @click.stop="askUnarchive(item)"
              />
              <v-btn
                v-else
                icon="mdi-archive-outline"
                size="small"
                variant="text"
                color="grey-darken-2"
                class="tl-archive-btn"
                aria-label="Archive transaction"
                v-tooltip="'Archive transaction'"
                @click.stop="askArchive(item)"
              />
            </div>
          </template>

          <template #no-data>
            <div class="tl-empty">
              <template v-if="search.trim() || hasFilters">
                <b>No matches</b> for the current search or filters. Try
                changing them.
              </template>
              <template v-else-if="isArchive">
                <b>No archived transactions yet.</b>
                <span>Archived transactions will appear here.</span>
              </template>
              <template v-else>
                <b>No transactions yet.</b>
                <span v-if="canManage">Use “New transaction” to start the first one.</span>
              </template>
            </div>
          </template>

          <template #body.append>
            <tr
              v-for="n in ghostRows"
              :key="`ghost-${n}`"
              class="tl-ghost"
              aria-hidden="true"
            >
              <td />
              <td v-for="h in headers" :key="h.key" />
            </tr>
          </template>
        </v-data-table>
      </div>

      <footer ref="footerEl" class="tl-pg">
        <div v-if="canManageArchive && selected.length >= 2" class="tl-bulk-actions" :class="{ 'tl-bulk-actions--floating': !footerVisible }" :style="!footerVisible ? bulkDockStyle : undefined" role="group" aria-label="Selected transaction actions">
          <span class="tl-bulk-count" aria-live="polite">{{ selected.length }} selected</span>
          <v-btn size="small" rounded="0" variant="outlined" color="primary" :prepend-icon="isArchive ? 'mdi-archive-arrow-up-outline' : 'mdi-archive-outline'" :disabled="bulkSaving" @click="askBulk(isArchive ? 'unarchive' : 'archive')">{{ isArchive ? 'Unarchive' : 'Archive' }}</v-btn>
          <fieldset class="tl-bulk-access" :disabled="bulkSaving">
            <legend>Access</legend>
            <div class="tl-bulk-access-track">
              <label :class="{ 'is-active': selectedAccess === 'private' }">
                <input type="radio" name="bulk-access" value="private" :checked="selectedAccess === 'private'" @click.prevent="askBulk('private')" />
                <span>Private</span>
              </label>
              <label :class="{ 'is-active': selectedAccess === 'public', 'is-public': selectedAccess === 'public' }">
                <input type="radio" name="bulk-access" value="public" :checked="selectedAccess === 'public'" @click.prevent="askBulk('public')" />
                <span>Public</span>
              </label>
            </div>
            <span v-if="selectedAccess === 'mixed'" class="tl-bulk-mixed">Mixed</span>
          </fieldset>
        </div>
        <div class="tl-per">
          <span>Items per page</span>
          <span class="tl-per-box" aria-label="Items per page: 8">
            <span>8</span>
            <v-icon size="18" aria-hidden="true">mdi-chevron-down</v-icon>
          </span>
        </div>
        <span class="tl-range">{{ rangeText }}</span>
        <div class="tl-pn" role="group" aria-label="Pagination">
          <button
            type="button"
            :disabled="navDisabled || currentPage <= 1"
            aria-label="First page"
            @click="goPage(1)"
          >
            <v-icon size="18">mdi-page-first</v-icon>
          </button>
          <button
            type="button"
            :disabled="navDisabled || currentPage <= 1"
            aria-label="Previous page"
            @click="goPage(currentPage - 1)"
          >
            <v-icon size="18">mdi-chevron-left</v-icon>
          </button>
          <button
            type="button"
            :disabled="navDisabled || currentPage >= pageCount"
            aria-label="Next page"
            @click="goPage(currentPage + 1)"
          >
            <v-icon size="18">mdi-chevron-right</v-icon>
          </button>
          <button
            type="button"
            :disabled="navDisabled || currentPage >= pageCount"
            aria-label="Last page"
            @click="goPage(pageCount)"
          >
            <v-icon size="18">mdi-page-last</v-icon>
          </button>
        </div>
      </footer>
    </v-card>

    <NewTransactionDialog
      v-model="dialog"
      :type-options="typeOptions"
      :office-options="officeOptions"
      :is-superadmin="isSuperadmin"
      :saving="saving"
      :error="error"
      @submit="createTx"
    />

    <ArchiveActionDialog
      v-model:open="actionOpen"
      :mode="actionMode"
      :transaction="actionTarget"
      :saving="actionSaving"
      @confirm="confirmAction"
    />

    <v-dialog v-model="bulkOpen" max-width="440" :persistent="bulkSaving">
      <v-card rounded="0">
        <v-card-title>{{ bulkAction === 'archive' ? 'Archive selected transactions?' : bulkAction === 'unarchive' ? 'Unarchive selected transactions?' : `Make selected transactions ${bulkAction}?` }}</v-card-title>
        <v-card-text>
          <p v-if="bulkAction === 'archive'">Move {{ bulkIds.length }} transactions to Archive? Workflow actions will pause until they are restored. Their records and history stay in the system.</p>
          <p v-else-if="bulkAction === 'unarchive'">Restore {{ bulkIds.length }} transactions to the active Transactions list?</p>
          <p v-else-if="bulkAction === 'public'">Make {{ bulkIds.length }} transactions visible to viewers on Track?</p>
          <p v-else>Hide {{ bulkIds.length }} transactions from viewers on Track?</p>
          <v-alert v-if="bulkError" type="error" variant="tonal" class="mt-3">{{ bulkError }}</v-alert>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn variant="text" :disabled="bulkSaving" @click="bulkOpen = false">Cancel</v-btn>
          <v-btn color="primary" variant="flat" :loading="bulkSaving" @click="confirmBulk">Confirm</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useTransactions } from '@/composables/useTransactions'
import { useTransactionTypes } from '@/composables/useTransactionTypes'
import { useOffices } from '@/composables/useOffices'
import { useAuth, isOfficeAdminUser } from '@/composables/useAuth'
import { useApi } from '@/composables/useApi'
import { useSmartPoll } from '@/composables/useSmartPoll'
import { toast } from '@/composables/useToast'
import LoadingVeil from '@/components/LoadingVeil.vue'
import { useEntryVeil } from '@/composables/useEntryVeil'
import StepProgress from '@/components/StepProgress.vue'
import NewTransactionDialog from '@/components/NewTransactionDialog.vue'
import ArchiveActionDialog from '@/components/ArchiveActionDialog.vue'
import { officeIcon } from '@/utils/officeIcons'
import { exportTransactionList } from '@/utils/transactionListExport'

const props = defineProps({
  archive: { type: Boolean, default: false },
})

const router = useRouter()
const { api } = useApi()
const isArchive = computed(() => props.archive)
const txStore = useTransactions({ archived: isArchive.value })
const { items, loading, meta, fetchAll, create, archive: archiveTx, unarchive, setPrivacy, bulkUpdate } = txStore

// Full-page loader on every visit: brief when cached rows are already
// painted, otherwise until the first fetch finishes.
const { entering, settle } = useEntryVeil()
const page = ref(1)
const { items: types, fetchAll: fetchTypes } = useTransactionTypes()
const { items: offices, fetchAll: fetchOffices } = useOffices()
const auth = useAuth()

const isSuperadmin = computed(() =>
  (auth.user.value?.roles || []).some((r) => r.code === 'superadmin')
)

const isOfficeAdmin = computed(() => isOfficeAdminUser(auth.user.value))

// Superadmins and office admins manage archiving and Track visibility.
// Office admins only receive rows already scoped to their office by the API.
const canManageArchive = computed(() => isSuperadmin.value || isOfficeAdmin.value)

const canManage = computed(() => isSuperadmin.value || auth.user.value?.office != null)

const dialog = ref(false)
const saving = ref(false)
const error = ref('')
const exporting = ref('')
const search = ref('')
const selected = ref([])
const tableWrap = ref(null)
const footerEl = ref(null)
const footerVisible = ref(false)
const bulkDockStyle = ref({})
let footerObserver
let wrapObserver

function updateBulkDock() {
  const left = tableWrap.value
    ? tableWrap.value.getBoundingClientRect().left + parseFloat(getComputedStyle(tableWrap.value).paddingLeft)
    : 16
  bulkDockStyle.value = {
    left: `${left}px`,
    maxWidth: `${Math.max(240, window.innerWidth - left - 16)}px`,
  }
}
const bulkOpen = ref(false)
const bulkSaving = ref(false)
const bulkAction = ref('archive')
const bulkIds = ref([])
const bulkError = ref('')
const filterType = ref(null)
const filterOffice = ref(null)
// Access column: null (all), 'public' or 'private'.
const filterAccess = ref(null)
const accessMenuOpen = ref(false)
const ACCESS_OPTIONS = [
  { value: null, title: 'All access' },
  { value: 'public', title: 'Public', hint: 'Viewers can find it on Track' },
  { value: 'private', title: 'Private', hint: 'Hidden from viewers' },
]
const dateFrom = ref('')
const dateTo = ref('')
const officeFilterSearch = ref('')
const typeFilterSearch = ref('')
const typeMenuOpen = ref(false)
const officeMenuOpen = ref(false)
const dateMenuOpen = ref(false)
const dateFromDraft = ref('')
const dateToDraft = ref('')

const actionOpen = ref(false)
const actionTarget = ref(null)
const actionMode = ref('archive')
const actionSaving = ref(false)
const privacySavingId = ref(null)

const hasFilters = computed(
  () => !!(filterType.value || filterOffice.value || filterAccess.value || dateFrom.value || dateTo.value)
)

function requestParams(pageNo) {
  return {
    q: search.value,
    page: pageNo,
    transaction_type_id: filterType.value || null,
    office_id: filterOffice.value || null,
    date_from: dateFrom.value || '',
    date_to: dateTo.value || '',
    access: filterAccess.value || '',
  }
}

async function exportAs(format) {
  if (exporting.value) return
  exporting.value = format
  try {
    const params = { ...requestParams(1), per_page: 100 }
    const endpoint = isArchive.value ? '/api/admin/transactions/archive' : '/api/admin/transactions'
    const rows = []
    let pageNo = 1
    let lastPage = 1
    do {
      const response = await api.get(endpoint, { params: { ...params, page: pageNo }, timeout: 20000 })
      rows.push(...(response.data?.data || []))
      lastPage = response.data?.meta?.last_page || 1
      pageNo += 1
    } while (pageNo <= lastPage)
    await exportTransactionList(format, rows, {
      archive: isArchive.value,
      includeAccess: canManageArchive.value,
      printedBy: auth.user.value?.name,
    })
  } catch (e) {
    toast.error(e?.response?.data?.message || 'Export failed. Please try again.')
  } finally {
    exporting.value = ''
  }
}

const typeOptions = computed(() => {
  const myOfficeId = auth.user.value?.office?.id ?? null
  return (types.value || [])
    .filter((t) => {
      // Superadmins can originate any type for any office.
      if (isSuperadmin.value) return true
      // The type-level allowlist decides who can create; the first station
      // no longer restricts the Originating Office.
      const ids = t.office_ids ?? (t.offices || []).map((o) => o.id)
      return !ids.length
        || (myOfficeId != null && ids.some((id) => Number(id) === Number(myOfficeId)))
    })
    .map((t) => ({
      id: t.id,
      label: t.name,
      name: t.name,
      code: t.code,
      // Ordered steps of the type's live workflow, for the dialog's flow preview.
      workflow_steps: t.workflow_steps ?? [],
    }))
})

const officeOptions = computed(() =>
  (offices.value || [])
    .filter(o => o.is_active !== false && o.is_active !== 0)
    .map(o => ({
      id: o.id,
      label: `${o.name} (${o.code})`,
      office: o,
      icon: officeIcon(o),
    }))
)

const filteredOfficeOptions = computed(() => {
  const q = officeFilterSearch.value.trim().toLowerCase()
  if (!q) return officeOptions.value
  return officeOptions.value.filter((o) =>
    `${o.label} ${o.office?.name || ""} ${o.office?.code || ""}`
      .toLowerCase()
      .includes(q)
  )
})

const filteredTypeOptions = computed(() => {
  const q = typeFilterSearch.value.trim().toLowerCase()
  if (!q) return types.value || []
  return (types.value || []).filter((t) =>
    `${t.name || ""} ${t.code || ""}`.toLowerCase().includes(q)
  )
})

function initialsOf(office) {
  const code = String(office?.code || "").trim()
  if (code) return code.slice(0, 2).toUpperCase()
  return (
    String(office?.name || "?")
      .trim()
      .split(/\s+/)
      .slice(0, 2)
      .map((part) => part[0] || "")
      .join("")
      .toUpperCase() || "?"
  )
}

function officeAvatarStyle() {
  return {
    display: "grid",
    placeItems: "center",
    width: "26px",
    height: "26px",
    flex: "none",
    marginRight: "10px",
    borderRadius: "50%",
    overflow: "hidden",
    border: "1px solid rgba(var(--v-theme-primary), 0.3)",
    background: "rgba(var(--v-theme-primary), 0.12)",
    color: "rgb(var(--v-theme-primary))",
    fontSize: "10.5px",
    fontWeight: "800",
    lineHeight: "1",
    textTransform: "uppercase",
  }
}

const headers = computed(() => {
  const base = [
    { title: 'Ref #', key: 'reference_number', width: '14%' },
    { title: 'Title', key: 'title', width: '18%' },
    { title: 'Transaction Type', key: 'type', sortable: false, width: '17%' },
    { title: 'Originating Office', key: 'office', sortable: false, width: '16%' },
    { title: 'Current Step', key: 'current_step', sortable: false, width: '21%' },
    { title: 'Created', key: 'created_at', width: '14%' },
  ]
  if (canManageArchive.value) {
    base.push({ title: 'Access', key: 'is_private', sortable: false, width: '110px', align: 'center' })
    base.push({ title: isArchive.value ? '' : 'Actions', key: 'actions', sortable: false, width: '64px', align: 'end' })
  }
  return base
})

// Server-filtered: the API already applies ?q= (ref/title) and paginates to
// 25 slim rows, so the table renders one light page instead of filtering
// thousands of heavy rows on a weak CPU. Keeps the `filtered` name so the
// template is untouched.
const filtered = computed(() => items.value || [])
const selectedAccess = computed(() => {
  const ids = new Set(selected.value)
  const rows = filtered.value.filter((row) => ids.has(row.id))
  if (!rows.length) return 'mixed'
  if (rows.every((row) => row.is_private)) return 'private'
  if (rows.every((row) => !row.is_private)) return 'public'
  return 'mixed'
})

// Client-side page count for the loaded 25-row server chunk at 8/page.
// Server jumps use `page`; in-chunk moves use `tablePage`.
const tablePage = ref(1)
watch([page, tablePage, search, filterType, filterOffice, filterAccess, dateFrom, dateTo], () => {
  selected.value = []
})
watch(items, (rows) => {
  const visible = new Set(rows.map((row) => row.id))
  selected.value = selected.value.filter((id) => visible.has(id))
})
const clientPages = computed(() => Math.max(1, Math.ceil((filtered.value || []).length / 8)))

// The footer drives whichever pager is active: server pages when the API
// reports more than one, otherwise the in-chunk pages of the loaded rows.
const currentPage = computed(() => (meta.value.lastPage > 1 ? page.value : tablePage.value))
const pageCount = computed(() => (meta.value.lastPage > 1 ? meta.value.lastPage : clientPages.value))
const navDisabled = computed(() => !!loading.value)

// Keep the eight-row rhythm: fill only the remaining slots with ghosts.
const ghostRows = computed(() => {
  const n = (filtered.value || []).length
  const used = n
    ? Math.max(0, Math.min(8, n - (tablePage.value - 1) * 8))
    : 1
  return Math.max(0, 8 - Math.max(1, used))
})

// Default-footer style range for the visible chunk: "1–8 of 25".
const rangeText = computed(() => {
  const n = (filtered.value || []).length
  if (!n) return '0 of 0'
  const start = (tablePage.value - 1) * 8 + 1
  return `${start}–${Math.min(tablePage.value * 8, n)} of ${n}`
})

function clearSearch() {
  search.value = ''
}

function openRow(event, row) {
  if (event.target.closest('.v-selection-control')) return
  go(row.item.id)
}

let searchTimer = null
watch(search, () => {
  // Debounced server search: one request per pause, not per keystroke —
  // critical on bad networks. Resets to page 1.
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(async () => {
    page.value = 1
    tablePage.value = 1
    try {
      await fetchAll(requestParams(1))
    } catch {
      /* error banner stays from last load */
    }
  }, 400)
})

let filterTimer = null
watch([filterType, filterOffice, filterAccess, dateFrom, dateTo], () => {
  if (filterTimer) clearTimeout(filterTimer)
  filterTimer = setTimeout(async () => {
    page.value = 1
    tablePage.value = 1
    try {
      await fetchAll(requestParams(1))
    } catch {
      /* error banner stays from last load */
    }
  }, 250)
})

watch(officeMenuOpen, (open) => {
  if (open) officeFilterSearch.value = ''
})

watch(typeMenuOpen, (open) => {
  if (open) typeFilterSearch.value = ''
})

function setTypeFilter(id) {
  filterType.value = id
  typeMenuOpen.value = false
}

function setOfficeFilter(id) {
  filterOffice.value = id
  officeMenuOpen.value = false
}

function setAccessFilter(value) {
  filterAccess.value = value
  accessMenuOpen.value = false
}

watch(dateMenuOpen, (open) => {
  if (!open) return
  dateFromDraft.value = dateFrom.value
  dateToDraft.value = dateTo.value
})

function applyDateFilter() {
  dateFrom.value = dateFromDraft.value
  dateTo.value = dateToDraft.value
  dateMenuOpen.value = false
}

function clearDateFilter() {
  dateFromDraft.value = ''
  dateToDraft.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  dateMenuOpen.value = false
}

function clearFilters() {
  filterType.value = null
  filterOffice.value = null
  filterAccess.value = null
  dateFrom.value = ''
  dateTo.value = ''
  typeMenuOpen.value = false
  officeMenuOpen.value = false
  accessMenuOpen.value = false
  dateMenuOpen.value = false
}

async function goToPage(p) {
  page.value = p
  tablePage.value = 1
  try {
    await fetchAll(requestParams(p))
  } catch {
    /* keep current rows */
  }
}

async function goPage(p) {
  const target = Math.min(pageCount.value, Math.max(1, Number(p) || 1))
  if (meta.value.lastPage > 1) {
    if (target === page.value) return
    await goToPage(target)
    return
  }
  tablePage.value = target
}

function stepColor(step) {
  if (!step) return 'grey'
  if (step.is_end) return 'success'
  if (step.is_start) return 'teal'
  return 'primary'
}

function stepIcon(step) {
  if (!step) return 'mdi-help-circle-outline'
  if (step.is_end) return 'mdi-flag-checkered'
  if (step.is_start) return 'mdi-play'
  return 'mdi-dots-horizontal-circle-outline'
}

function fmtDate(iso) {
  if (!iso) return 'N/A'
  return new Date(iso).toLocaleDateString('en-PH', {
    timeZone: 'Asia/Manila',
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  })
}

function openCreate() {
  error.value = ''
  dialog.value = true
}

function askArchive(item) {
  error.value = ''
  actionMode.value = 'archive'
  actionTarget.value = item
  actionOpen.value = true
}

function askUnarchive(item) {
  error.value = ''
  actionMode.value = 'unarchive'
  actionTarget.value = item
  actionOpen.value = true
}

async function togglePrivacy(item, value) {
  if (privacySavingId.value !== null) return
  privacySavingId.value = item.id
  error.value = ''
  try {
    await setPrivacy(item.id, value)
    item.is_private = !!value
    toast.success(
      value
        ? 'Transaction is now private: hidden from viewers.'
        : 'Transaction is now public: viewers can find it on Track.',
    )
  } catch (e) {
    error.value = e?.response?.data?.message || 'Privacy update failed.'
  } finally {
    privacySavingId.value = null
  }
}

function askBulk(action) {
  if (!canManageArchive.value || selected.value.length < 2) return
  if (action === selectedAccess.value) return
  bulkAction.value = action
  bulkIds.value = [...selected.value]
  bulkError.value = ''
  bulkOpen.value = true
}

async function confirmBulk() {
  if (bulkIds.value.length < 2 || bulkSaving.value) return
  bulkSaving.value = true
  bulkError.value = ''
  try {
    const action = ['archive', 'unarchive'].includes(bulkAction.value) ? bulkAction.value : 'privacy'
    await bulkUpdate(bulkIds.value, action, bulkAction.value === 'private')
    toast.success(['archive', 'unarchive'].includes(action)
      ? `${bulkIds.value.length} transactions ${action === 'archive' ? 'archived' : 'unarchived'}.`
      : `${bulkIds.value.length} transactions made ${bulkAction.value}.`)
    bulkOpen.value = false
    selected.value = []
  } catch (e) {
    bulkError.value = e?.response?.data?.message || 'Selected transactions could not be updated.'
    return
  } finally {
    bulkSaving.value = false
  }
  try {
    await fetchAll(requestParams(page.value))
  } catch {
    error.value = 'Transactions updated. Refresh the page to see the latest list.'
  }
}

async function confirmAction() {
  if (!actionTarget.value) return
  const isArchiving = actionMode.value === 'archive'
  actionSaving.value = true
  error.value = ''
  try {
    if (isArchiving) await archiveTx(actionTarget.value.id)
    else await unarchive(actionTarget.value.id)
    toast.success(isArchiving ? 'Transaction archived.' : 'Transaction unarchived.')
    actionOpen.value = false
    actionTarget.value = null
    await fetchAll(requestParams(page.value))
  } catch (e) {
    error.value = e?.response?.data?.message || (isArchiving ? 'Archive failed.' : 'Unarchive failed.')
  } finally {
    actionSaving.value = false
  }
}

function go(id) {
  const query = isArchive.value ? { from: 'archive' } : {}
  router.push({ path: `/transactions/${id}`, query })
}

async function createTx(payload) {
  saving.value = true
  error.value = ''
  try {
    const body = {
      transaction_type_id: payload?.transaction_type_id,
      title: payload?.title || null,
    }
    // Office is only a choice for superadmins; admins/employees are
    // created under their own office automatically.
    if (isSuperadmin.value) body.office_id = payload?.office_id ?? null
    const tx = await create(body)
    dialog.value = false
    await fetchAll(requestParams(page.value))
    go(tx.id)
  } catch (e) {
    const errs = e?.response?.data?.errors
    const first = errs && Object.values(errs).find(Boolean)
    const msg = Array.isArray(first) ? first[0] : first
    error.value = msg || e?.response?.data?.message || 'Create failed.'
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  updateBulkDock()
  window.addEventListener('resize', updateBulkDock)
  wrapObserver = new ResizeObserver(updateBulkDock)
  wrapObserver.observe(tableWrap.value)
  footerObserver = new IntersectionObserver(([entry]) => {
    footerVisible.value = entry.isIntersecting
  })
  footerObserver.observe(footerEl.value)
  // Fire together: each paints its cache synchronously on invocation and
  // revalidates in parallel, so the table never waits behind the lookups.
  fetchTypes().catch(() => {})
  // The full office list is superadmin-only (office admins get a 403).
  if (isSuperadmin.value) fetchOffices().catch(() => {})
  settle(fetchAll(requestParams(page.value)), { warm: !loading.value })
})

onUnmounted(() => {
  window.removeEventListener('resize', updateBulkDock)
  wrapObserver?.disconnect()
  footerObserver?.disconnect()
})

// Silent 20s smart-poll: refresh rows in place without loader flash,
// page reload, or losing search/sort/pagination/scroll.
useSmartPoll(async () => {
  // Skip while creating/archiving to avoid clobbering the dialogs.
  if (saving.value || dialog.value || actionOpen.value || bulkOpen.value || bulkSaving.value) return
  try {
    await fetchAll({ ...requestParams(page.value), silent: true })
  } catch {
    /* next tick retries */
  }
})
</script>

<style scoped>
/* ==========================================================================
   Transactions — sharp panel, header, table and footer
   (visual port of the Offices / Transaction Types design system)
   ========================================================================== */
.tl-page {
    --tl-ink: rgb(var(--v-theme-on-surface));
    --tl-muted: rgb(var(--v-theme-secondary));
    --tl-line: rgba(var(--v-border-color), var(--v-border-opacity));
    --tl-panel: rgb(var(--v-theme-surface));
    --tl-field: #f4f6fb;
    --tl-hover: #f3f6fc;
    --tl-blue: #005EED;
    --tl-blue-bg: #e8eeff;
    --tl-ok: #1b7a3d;
    --tl-ok-bg: #e3f5ea;
    --tl-ring: rgba(29, 63, 174, 0.28);
    overflow: hidden;
    background: var(--tl-panel);
    border: 1px solid var(--tl-line);
    box-shadow: 0 10px 30px -18px rgba(20, 33, 61, 0.3);
    font-variant-numeric: tabular-nums;
}
html.dark .tl-page {
    --tl-field: #1c2645;
    --tl-hover: #1d2745;
    --tl-blue: #6f8cff;
    --tl-blue-bg: #25306a;
    --tl-ok: #3fbf6f;
    --tl-ok-bg: #16382a;
    --tl-ring: rgba(138, 161, 255, 0.38);
    box-shadow: 0 10px 30px -18px rgba(0, 0, 0, 0.65);
}
.tl-page button:focus-visible,
.tl-page a:focus-visible {
    outline: 3px solid var(--tl-ring);
    outline-offset: 2px;
}

/* ---- Header ---- */
.tl-hd {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 22px 28px;
    border-bottom: 3px solid var(--tl-blue);
    flex-wrap: wrap;
}
.tl-badge {
    display: grid;
    place-items: center;
    width: 52px;
    height: 52px;
    flex: none;
    background: var(--tms-grad);
    color: #fff;
}
.tl-hd-main {
    flex: 1 1 320px;
    min-width: 0;
}
.tl-title {
    margin: 0;
    color: var(--tl-ink);
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -0.015em;
    line-height: 1.2;
}
.tl-sub {
    margin: 4px 0 0;
    color: var(--tl-muted);
    font-size: 13.5px;
    font-weight: 500;
    line-height: 1.4;
}
.tl-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    min-width: 0;
    max-width: 100%;
    margin-left: auto;
}
.tl-export {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 40px;
    padding: 0 13px;
    border: 1px solid var(--tl-line);
    border-radius: 0;
    background: var(--tl-panel);
    color: var(--tl-ink);
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}
.tl-export:disabled { opacity: .55; cursor: not-allowed; }
.tl-search {
    position: relative;
    width: 320px;
    flex: 1 1 320px;
    max-width: 320px;
    min-width: 0;
}
.tl-search-icon {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--tl-muted);
    pointer-events: none;
}
.tl-search-input {
    width: 100%;
    height: 46px;
    padding: 0 14px 0 42px;
    border: 1px solid var(--tl-line);
    border-radius: 0;
    background: var(--tl-field);
    color: var(--tl-ink);
    font: inherit;
    font-size: 14.5px;
    font-weight: 500;
    transition:
        border-color 0.15s,
        box-shadow 0.15s,
        background 0.15s;
}
/* Room for the clear button only while there is text to clear, so the
   placeholder isn't squeezed. */
.tl-search-input:not(:placeholder-shown) {
    padding-right: 40px;
}
.tl-search-input::placeholder {
    color: var(--tl-muted);
    opacity: 0.9;
}
.tl-search-input:hover {
    border-color: rgba(var(--v-border-color), 0.8);
}
.tl-search-input:focus {
    outline: none;
    border-color: transparent;
    background: var(--tl-panel);
}
.tl-search-input::-webkit-search-cancel-button {
    display: none;
}
.tl-clear {
    position: absolute;
    right: 6px;
    top: 50%;
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    padding: 0;
    transform: translateY(-50%);
    border: 0;
    border-radius: 0;
    background: none;
    color: var(--tl-muted);
    cursor: pointer;
}
.tl-clear:hover {
    background: var(--tl-line);
}
.tl-add {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 46px;
    padding: 0 20px;
    flex: none;
    border: 1.5px solid var(--tl-blue);
    border-radius: 0;
    background: var(--tms-grad);
    color: #fff;
    font: inherit;
    font-size: 14.5px;
    font-weight: 700;
    white-space: nowrap;
    cursor: pointer;
    transition: filter 0.15s;
}
.tl-add:hover {
    filter: brightness(0.94);
}

/* ---- Alerts + table shell ---- */
.tl-alert {
    margin: 16px 28px 0 !important;
    border-radius: 0 !important;
}

/* ---- Filters ---- */
.tl-th-filter {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 100%;
    padding: 0;
    border: 0;
    background: none;
    color: inherit;
    font: inherit;
    font-size: inherit;
    font-weight: inherit;
    letter-spacing: inherit;
    text-transform: inherit;
    white-space: normal;
    cursor: pointer;
}
.tl-th-filter span {
    flex: 1 1 auto;
    min-width: 0;
    line-height: 1.15;
    white-space: normal;
}
.tl-th-filter .v-icon {
    flex: none;
    opacity: 1;
    transition: color 0.15s;
}
.tl-th-filter:hover .v-icon,
.tl-th-filter.is-active .v-icon {
    color: var(--tl-blue);
}
.tl-th-filter.is-active {
    color: var(--tl-blue);
}
.tl-table :deep(thead th .tl-th-filter .v-icon) {
    color: var(--tl-muted) !important;
    opacity: 1 !important;
}
.tl-table :deep(thead th .tl-th-filter:hover .v-icon),
.tl-table :deep(thead th .tl-th-filter.is-active .v-icon) {
    color: var(--tl-blue) !important;
}
.tl-clear-filters {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 40px;
    padding: 0 12px;
    flex: none;
    border: 1.5px solid var(--tl-line);
    border-radius: 0;
    background: var(--tl-panel);
    color: var(--tl-muted);
    font: inherit;
    font-size: 12.5px;
    font-weight: 700;
    white-space: nowrap;
    cursor: pointer;
}
.tl-clear-filters:hover {
    background: var(--tl-hover);
    color: var(--tl-ink);
}

.tl-wrap {
    min-width: 0;
    padding: 20px 28px 0;
}
.tl-table {
    --v-table-row-height: var(--tms-row);
    --v-table-header-height: 44px;
    width: 100%;
    min-width: 0;
    background: transparent !important;
}
.tl-table :deep(.v-table__wrapper) {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: var(--tl-muted) var(--tl-field);
}
.tl-table :deep(.v-table__wrapper::-webkit-scrollbar) {
    width: 10px;
    height: 10px;
}
.tl-table :deep(.v-table__wrapper::-webkit-scrollbar-track) {
    background: var(--tl-field);
}
.tl-table :deep(.v-table__wrapper::-webkit-scrollbar-thumb) {
    border: 2px solid var(--tl-field);
    background: var(--tl-muted);
}
.tl-table :deep(table) {
    width: 100%;
    min-width: 960px;
    border-collapse: collapse;
    table-layout: fixed;
}
.tl-table :deep(thead th.v-data-table__th) {
    height: 44px;
    padding: 0 14px !important;
    border: 0 !important;
    border-bottom: 1px solid var(--tl-line) !important;
    border-radius: 0 !important;
    background: var(--tl-field) !important;
    color: var(--tl-muted) !important;
    font-size: 12px !important;
    font-weight: 800 !important;
    letter-spacing: 0.06em !important;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}
.tl-table :deep(thead th.v-data-table__th .v-data-table-header__content) {
    color: var(--tl-muted) !important;
    font-weight: 800 !important;
    letter-spacing: 0.06em !important;
    text-transform: uppercase;
}
.tl-table :deep(thead th.v-data-table__th .v-icon) {
    color: var(--tl-muted) !important;
    opacity: 0.65;
}
.tl-table :deep(tbody td) {
    height: var(--tms-row);
    padding: 8px 14px !important;
    border: 0 !important;
    border-bottom: 1px solid var(--tl-line) !important;
    border-radius: 0 !important;
    color: var(--tl-ink);
    font-size: 14.5px;
    vertical-align: middle;
}
/* Rows open the transaction detail — make the affordance obvious. */
.tl-table :deep(tbody tr:not(.tl-ghost)) {
    cursor: pointer;
}
.tl-table :deep(tbody tr:not(.tl-ghost):hover) {
    background: var(--tl-hover) !important;
}
.tl-table :deep(tbody tr.tl-ghost) {
    pointer-events: none;
}
.tl-table :deep(tbody tr.tl-ghost td) {
    height: var(--tms-row);
    padding: 8px 14px !important;
    border-bottom: 1px solid var(--tl-line) !important;
}
.tl-table :deep(.v-data-table-rows-no-data td) {
    height: var(--tms-row) !important;
    padding: 0 !important;
    border-bottom: 1px solid var(--tl-line) !important;
}
.tl-private {
    display: flex;
    align-items: center;
    justify-content: center;
}

.tl-switch {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--tl-muted);
    font: inherit;
    cursor: pointer;
}

.tl-switch:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

.tl-switch-track {
    position: relative;
    width: 34px;
    height: 20px;
    flex: none;
    border: 1px solid var(--tl-line);
    background: var(--tl-field);
    transition: background 0.15s, border-color 0.15s;
}

.tl-switch-thumb {
    position: absolute;
    top: 2px;
    left: 2px;
    width: 14px;
    height: 14px;
    background: var(--tl-muted);
    transition: transform 0.15s, background 0.15s;
}

.tl-switch.is-on .tl-switch-track {
    background: var(--tl-ok-bg);
    border-color: var(--tl-ok);
}

.tl-switch.is-on .tl-switch-thumb {
    background: var(--tl-ok);
    transform: translateX(14px);
}

.tl-switch-label {
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.tl-switch.is-on .tl-switch-label {
    color: var(--tl-ok);
}

.tl-empty {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 5px;
    min-height: var(--tms-row);
    padding: 0 14px;
    color: var(--tl-muted);
    font-size: 14px;
    font-weight: 500;
    text-align: center;
}
.tl-empty b {
    color: var(--tl-ink);
}

/* ---- Cells ---- */
/* Titles and transaction types wrap to at most two lines (full text on hover);
   the office chip stays a single centered chip. Full values remain visible on
   the detail page. */
.tl-name {
    display: -webkit-box;
    max-width: 100%;
    overflow: hidden;
    color: var(--tl-ink);
    font-weight: 700;
    line-height: 1.35;
    white-space: normal;
    overflow-wrap: anywhere;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    line-clamp: 2;
}
/* Originating office sits centered in its column. */
.tl-th-office {
    width: 100%;
    justify-content: center;
}
.tl-office-cell {
    display: flex;
    justify-content: center;
    width: 100%;
}
/* Originating office: icon chip showing only the code; the full office
   name is the tooltip. Same pattern as the Transaction Types table. */
.tl-office-chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    max-width: 100%;
    padding: 4px 10px 4px 5px;
    background: var(--tl-blue-bg);
    color: var(--tl-blue);
    font-size: 13px;
    font-weight: 700;
    line-height: 1.25;
    vertical-align: middle;
}
.tl-office-chip:hover {
    filter: brightness(0.97);
}
.tl-office-icon {
    width: 22px;
    height: 22px;
    flex: none;
    object-fit: contain;
}
.tl-office-icon-ph {
    display: grid;
    place-items: center;
    width: 22px;
    height: 22px;
    flex: none;
    background: var(--tl-panel);
    color: var(--tl-blue);
    font-size: 12px;
    font-weight: 800;
    line-height: 1;
    border-radius: 50%;
}
.tl-office-code {
    overflow: hidden;
    letter-spacing: 0.02em;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.tl-dash {
    color: var(--tl-muted);
}
.tl-date {
    font-weight: 700;
}
.tx-chip {
    height: auto !important;
    min-height: 24px;
    max-width: 100%;
    padding-block: 2px;
}
.tx-chip :deep(.v-chip__content) {
    max-width: 100%;
    white-space: normal;
    overflow: visible;
    text-overflow: clip;
}
.tx-chip-text {
    display: -webkit-box;
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    line-height: 1.25;
    white-space: normal;
    overflow-wrap: anywhere;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    line-clamp: 2;
}

/* ---- Footer ---- */
.tl-pg {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 20px;
    padding: 16px 28px 20px;
    color: var(--tl-muted);
    font-size: 14px;
    flex-wrap: wrap;
}
.tl-per {
    display: flex;
    align-items: center;
    gap: 10px;
}
.tl-bulk-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    margin-right: auto;
}
.tl-bulk-actions--floating {
    position: fixed;
    bottom: 16px;
    z-index: 10;
    padding: 10px;
    border: 1px solid var(--tl-line);
    background: var(--tl-panel);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.14);
}
.tl-bulk-count {
    margin-right: 8px;
    color: var(--tl-ink);
    font-size: 13px;
    font-weight: 700;
}
.tl-bulk-access {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0;
    padding: 0;
    border: 0;
    min-width: 0;
}
.tl-bulk-access legend {
    float: left;
    padding: 0 6px 0 0;
    color: var(--tl-muted);
    font-size: 12px;
    font-weight: 700;
}
.tl-bulk-access-track {
    display: inline-flex;
    gap: 2px;
    padding: 2px;
    border: 1px solid var(--tl-line);
    border-radius: 999px;
    background: var(--tl-field);
}
.tl-bulk-access-track label {
    position: relative;
    padding: 5px 9px;
    border-radius: 999px;
    color: var(--tl-muted);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.tl-bulk-access-track label.is-active {
    background: var(--tl-ink);
    color: var(--tl-panel);
}
.tl-bulk-access-track label.is-public {
    background: var(--tl-ok);
}
.tl-bulk-access-track input {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    opacity: 0;
    cursor: pointer;
}
.tl-bulk-access-track label:has(input:focus-visible) {
    outline: 3px solid var(--tl-ring);
    outline-offset: 2px;
}
.tl-bulk-mixed {
    color: var(--tl-muted);
    font-size: 12px;
}
.tl-per-box {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-width: 76px;
    height: 40px;
    padding: 0 8px 0 12px;
    border: 1.5px solid var(--tl-line);
    background: var(--tl-panel);
    color: var(--tl-ink);
    font-weight: 700;
}
.tl-per-box :deep(.v-icon) {
    color: var(--tl-muted);
}
.tl-range {
    color: var(--tl-ink);
    font-weight: 700;
}
.tl-pn {
    display: flex;
    gap: 4px;
}
.tl-pn button {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    padding: 0;
    border: 1.5px solid var(--tl-line);
    border-radius: 0;
    background: var(--tl-panel);
    color: var(--tl-ink);
    cursor: pointer;
}
.tl-pn button:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

@media (max-width: 900px) {
    .tl-tools {
        flex: 1 1 100%;
        margin-left: 0;
    }
    .tl-search {
        flex-basis: 100%;
        max-width: none;
    }
}
@media (max-width: 760px) {
    .tl-hd {
        padding: 18px 16px;
    }
    .tl-title {
        font-size: 20px;
    }
    .tl-wrap {
        padding: 16px 16px 0;
    }
    .tl-pg {
        justify-content: center;
        padding: 16px;
    }
    .tl-bulk-actions {
        flex: 1 1 100%;
    }
}
@media (max-width: 520px) {
    .tl-tools {
        gap: 8px;
    }
    .tl-clear-filters {
        flex: 0 0 28px;
        width: 28px;
        padding: 0;
        gap: 0;
        justify-content: center;
    }
    .tl-clear-filters-label {
        display: none;
    }
    .tl-add {
        padding: 0 16px;
    }
}
</style>
