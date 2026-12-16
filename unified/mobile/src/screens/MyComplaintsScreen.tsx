/**
 * OROCONNECT — Resident complaints + admin response (GET /complaint/user/{id}).
 */

import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { isAxiosError } from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    ActivityIndicator,
    FlatList,
    Pressable,
    RefreshControl,
    StyleSheet,
    Text,
    View,
} from 'react-native';

import { AuthenticatedComplaintImage } from '@/src/components/AuthenticatedComplaintImage';
import { Card } from '@/src/components/Card';
import { AppHeader } from '@/src/components/AppHeader';
import { EmptyState } from '@/src/components/EmptyState';
import { StatusBadge } from '@/src/components/StatusBadge';
import { useAuth } from '@/src/context/AuthContext';
import { TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout';
import type { ComplaintsStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { accent, background, border, info, textPrimary, textSecondary } from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';
import type { Complaint, ListComplaintsApiResponse } from '@/src/types/complaint';
import { ownedComplaints } from '@/src/utils/complaintWorkflow';

type Props = NativeStackScreenProps<ComplaintsStackParamList, 'MyComplaints'>;

function formatListDate(iso?: string): string {
  if (!iso) return '—';
  const value=/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/.test(iso)?iso.replace(' ','T')+'Z':iso;
  const d = new Date(value);
  if (Number.isNaN(d.getTime())) {
    return String(iso).replace('T', ' ').slice(0, 16);
  }
  return d.toLocaleString('en-PH', {timeZone:'Asia/Manila', year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function MyComplaintsScreen({ navigation }: Props) {
  const { user, signOut } = useAuth();
  const userId = user?.id;
  const [result, setResult] = useState<{ owner?: number; rows: Complaint[] }>({ rows: [] });
  const items = result.owner === userId ? result.rows : [];
  const [error, setError] = useState('');
  const generation = useRef(0);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const hasFocusedOnce = useRef(false);

  useEffect(() => {
    hasFocusedOnce.current = false;
  }, [user?.id]);

  const load = useCallback(async (): Promise<void> => {
    const token = ++generation.current;
    const current = () => token === generation.current;
    setError('');
    if (!userId) { setResult({ rows: [] }); setLoading(false); setRefreshing(false); return; }
    try {
      const { data } = await api.get<ListComplaintsApiResponse>(`/complaint/user/${userId}`);
      if (!current()) return;
      const rows = data.success ? ownedComplaints(data.data?.complaints, userId) : null;
      if (!rows) throw new Error(data.message || 'Could not load complaints.');
      setResult({ owner: userId, rows });
    } catch (failure) {
      if (!current()) return;
      setResult({ owner: userId, rows: [] });
      if (isAxiosError(failure) && failure.response?.status === 401) return;
      setError(isAxiosError(failure) ? failure.response?.data?.message || 'Could not load complaints. Tap to retry.' : failure instanceof Error ? failure.message : 'Could not load complaints.');
    } finally { if (current()) { setLoading(false); setRefreshing(false); } }
  }, [userId]);

  useFocusEffect(
    useCallback(() => {
      if (!userId) {
        setLoading(false);
        return;
      }
      if (!hasFocusedOnce.current) {
        setLoading(true);
      } else {
        setRefreshing(true);
      }
      void load().finally(() => {
        hasFocusedOnce.current = true;
      });
      return () => { generation.current++; };
    }, [userId, load])
  );

  const onRefresh = () => {
    if (!userId) return;
    setRefreshing(true);
    void load();
  };

  if (!user) {
    return (
      <View style={globalStyles.containerCentered}>
        <Text style={[globalStyles.hint, { color: textSecondary, marginBottom: 12, textAlign: 'center' }]}>
          Your session is missing.
        </Text>
        <Pressable
          onPress={() => void signOut()}
          style={({ pressed }) => [globalStyles.buttonPrimary, pressed && { opacity: 0.9 }]}>
          <Text style={globalStyles.buttonPrimaryText}>Back to login</Text>
        </Pressable>
      </View>
    );
  }

  if (loading) {
    return (
      <View style={globalStyles.containerCentered}>
        <ActivityIndicator size="large" color={accent} />
        <Text style={[globalStyles.loadingText, { marginTop: 12 }]}>Loading…</Text>
      </View>
    );
  }

  return (
    <View style={styles.wrap}>
      <FlatList
        data={items}
        keyExtractor={(item, index) => String(item.id ?? index)}
        contentContainerStyle={items.length === 0 ? styles.emptyGrow : styles.listPad}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={accent} />
        }
        ListHeaderComponent={
          <View><AppHeader title="My complaints" subtitle="Track reports and barangay responses." />
            {error ? <Pressable accessibilityRole="button" onPress={onRefresh}><Text style={globalStyles.hint}>{error}</Text></Pressable> : null}</View>
        }
        ListEmptyComponent={<EmptyState icon="chatbubbles-outline" message={error ? 'Complaints could not be loaded' : 'No records yet'} />}
        renderItem={({ item }) => {
          return (
            <Card style={styles.cardMargin}>
              <View style={styles.topRow}>
                <Text style={styles.category}>{item.category}</Text>
                <StatusBadge status={item.status} />
              </View>
              <Text style={styles.category}>Reference {item.reference??`C-${String(item.id).padStart(8,'0')}`}</Text>
              {item.subject?<Text style={styles.category}>{item.subject}</Text>:null}
              {item.status==='pending'||item.status==='rejected'?<Text style={styles.muted}>Legacy recorded status; no historical receipt or decision is inferred.</Text>:null}
              <Text style={styles.body}>{item.complaint_text}</Text>
              {item.image ? (
                <AuthenticatedComplaintImage complaintId={item.id} style={styles.thumb} />
              ) : null}
              {item.response ? (
                <View style={styles.responseBox}>
                  <Text style={styles.responseLabel}>Admin response</Text>
                  <Text style={styles.responseText}>{item.response}</Text>
                </View>
              ) : (
                <Text style={styles.muted}>No response yet.</Text>
              )}
              {item.created_at ? (
                <Text style={styles.date}>Submitted: {formatListDate(item.created_at)}</Text>
              ) : null}
              {item.resolution?<View style={styles.responseBox}><Text style={styles.responseLabel}>Recorded resolution</Text><Text style={styles.responseText}>{item.resolution}</Text></View>:null}
              {item.closure_reason?<Text style={styles.muted}>Closure: {item.closure_reason.replace(/_/g,' ')}</Text>:null}
              {item.history?.length?<View><Text style={styles.responseLabel}>Recorded history</Text>{item.history.map(e=><View key={e.event_id} style={styles.responseBox}><Text style={styles.date}>{formatListDate(e.recorded_at)} · {e.staff_name??'Resident submission'} · {(e.status??e.event).replace(/_/g,' ')}</Text>{e.reason?<Text style={styles.body}>{e.reason}</Text>:null}{e.response?<Text style={styles.responseText}>{e.response}</Text>:null}{e.resolution?<Text style={styles.responseText}>{e.resolution}</Text>:null}</View>)}{item.history_truncated?<Text style={styles.muted}>Latest 50 events shown. Older audit evidence is retained.</Text>:null}</View>:null}
            </Card>
          );
        }}
        ListFooterComponent={
          <Pressable
            onPress={() => navigation.navigate('Complaint')}
            style={({ pressed }) => [
              globalStyles.buttonPrimary,
              { marginTop: 8, marginBottom: 24 },
              pressed && { opacity: 0.9 },
            ]}>
            <Text style={globalStyles.buttonPrimaryText}>New complaint</Text>
          </Pressable>
        }
      />
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    backgroundColor: background,
    paddingHorizontal: 14,
    paddingTop: 8,
  },
  listPad: {
    paddingBottom: TAB_BAR_SCROLL_PADDING,
  },
  emptyGrow: {
    flexGrow: 1,
    paddingBottom: TAB_BAR_SCROLL_PADDING,
  },
  cardMargin: {
    marginBottom: 10,
  },
  topRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
    marginBottom: 8,
  },
  category: {
    flex: 1,
    fontSize: 15,
    fontWeight: '800',
    color: textPrimary,
  },
  body: {
    fontSize: 14,
    marginBottom: 10,
    color: textSecondary,
    lineHeight: 20,
  },
  thumb: {
    width: '100%',
    height: 180,
    marginBottom: 12,
    borderRadius: 14,
    backgroundColor: 'rgba(10,22,40,0.9)',
    borderWidth: 1,
    borderColor: border,
  },
  responseBox: {
    marginTop: 4,
    padding: 12,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: border,
    backgroundColor: 'rgba(52,152,219,0.08)',
  },
  responseLabel: {
    fontSize: 11,
    fontWeight: '800',
    color: info,
    marginBottom: 6,
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  responseText: {
    fontSize: 14,
    color: textPrimary,
    lineHeight: 20,
  },
  muted: {
    fontSize: 13,
    marginTop: 4,
    color: textSecondary,
    fontStyle: 'italic',
  },
  date: {
    fontSize: 12,
    marginTop: 10,
    color: textSecondary,
  },
});
