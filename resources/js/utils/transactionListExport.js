import { downloadPdf, downloadXlsx } from '@/utils/reportExport'

const createdDate = (value) => value
    ? new Date(value).toLocaleString('en-PH', { timeZone: 'Asia/Manila', dateStyle: 'medium', timeStyle: 'short' })
    : ''

export async function exportTransactionList(format, rows, { archive = false, includeAccess = false, printedBy = '' } = {}) {
    const title = archive ? 'Transaction Archive' : 'Transactions'
    const filename = archive ? 'transaction-archive' : 'transactions'
    const columns = [
        { label: 'Reference', value: (row) => row.reference_number || `#${row.id}` },
        { label: 'Title', value: (row) => row.title || '' },
        { label: 'Transaction Type', value: (row) => row.transaction_type?.name || row.transaction_type_name || '' },
        { label: 'Originating Office', value: (row) => row.office?.name || row.office_name || '' },
        { label: 'Current Step', value: (row) => row.current_step?.name || '' },
        { label: 'Status', value: (row) => row.is_archive ? 'Archived' : row.is_done ? 'Released' : 'Open' },
        { label: 'Created', value: (row) => createdDate(row.created_at) },
    ]
    if (includeAccess) columns.push({ label: 'Access', value: (row) => row.is_private ? 'Private' : 'Public' })

    const payload = {
        title,
        subtitle: `${rows.length} matching ${rows.length === 1 ? 'transaction' : 'transactions'}`,
        sections: [{ title, columns, rows }],
    }
    if (format === 'excel') await downloadXlsx(`${filename}.xlsx`, payload)
    else await downloadPdf(`${filename}.pdf`, { ...payload, printedBy })
}
