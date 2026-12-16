import React, { useEffect, useRef, useState } from 'react';
import { AppState, Button, ScrollView, Text } from 'react-native';
import api from '../services/api';
import { SensitiveScreen } from '../features/security/SensitiveScreen';
import { paymentPdfBase64 } from '../features/payments/paymentPdf';
import { requireOptionalNativeModule } from 'expo-modules-core';

type Receipt = { id: string; receipt_number: string; request_id: number; amount_centavos: number; currency: string; status: string; reversal_history?: { id: string; kind: string; reason_code: string; created_at: string }[] };
export function PaymentRecordsScreen() {
  const [rows, setRows] = useState<Receipt[]>([]), [message, setMessage] = useState(''), [busy, setBusy] = useState(false);
  const epoch = useRef(0);
  useEffect(() => { const invalidate = () => { epoch.current++; }; const s = AppState.addEventListener('change', v => { if (v !== 'active') { invalidate(); setRows([]); setBusy(false); } }); return () => { invalidate(); s.remove(); }; }, []);
  const load = async () => { if (busy) return; const e = epoch.current; setBusy(true); setRows([]);
    try { const r = await api.get('/services/receipts'); if (e === epoch.current) { if (!r.data.success || !Array.isArray(r.data.data?.receipts)) throw Error(); setRows(r.data.data.receipts); setMessage('Most recent 200 server-owned payment records.'); } }
    catch { if (e === epoch.current) setMessage('Records unavailable. No payment status assumed.'); }
    finally { if (e === epoch.current) setBusy(false); } };
  const print = async (id: string) => {
    if (busy) return; const e = epoch.current; setBusy(true);
    let response: unknown;
    try {
      const native = requireOptionalNativeModule<{ printPaymentPdf(base64: string): Promise<{ status: string }> }>('OroConnectKyc');
      if (!native) throw Error('Native print/save build required');
      const r = await api.get('/services/receipt-pdf', { params: { receipt_id: id }, responseType: 'arraybuffer' }); response = r.data;
      if (e !== epoch.current) return;
      const result = await native.printPaymentPdf(paymentPdfBase64(response));
      if (e === epoch.current) setMessage(result.status === 'dialog_requested_not_printed'
        ? 'System print/save dialog requested. Confirm completion on your phone.' : 'Print/save completion is unverified.');
    } catch { if (e === epoch.current) setMessage('Print/save unavailable. No payment state changed.'); }
    finally { if (response instanceof ArrayBuffer) new Uint8Array(response).fill(0); if (e === epoch.current) setBusy(false); }
  };
  return <SensitiveScreen><ScrollView contentContainerStyle={{ padding: 20, gap: 12 }}><Text accessibilityRole="header">My payment records</Text><Text>Not official tax receipts.</Text><Button title="Load my records" disabled={busy} onPress={() => void load()} /><Text>{message}</Text>{rows.map(r => <React.Fragment key={r.id}><Text>{r.receipt_number}; request {r.request_id}; {r.currency} {(r.amount_centavos / 100).toFixed(2)}; {r.status}</Text>{(r.reversal_history ?? []).map(h => <Text key={h.id}>{h.kind}: {h.reason_code}; {h.created_at}</Text>)}<Button title="Print or save this payment PDF" disabled={busy} onPress={() => void print(r.id)} /></React.Fragment>)}</ScrollView></SensitiveScreen>;
}
export { OroBotScreen as ServiceAssistantScreen } from '../features/orobot/OroBotScreen';
