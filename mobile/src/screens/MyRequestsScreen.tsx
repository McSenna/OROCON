/**
 * OROCONNECT — list document requests for the logged-in user (GET document/user/{id}).
 * FlatList + pull-to-refresh + refetch when the screen gains focus (see admin status updates).
 */

import { useFocusEffect } from '@react-navigation/native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import { useCallback } from 'react';
import {
    ActivityIndicator,
    FlatList,
    Pressable,
    RefreshControl,
    StyleSheet,
    Text,
    View,
} from 'react-native';

import { AppHeader } from '@/src/components/AppHeader';
import { EmptyState } from '@/src/components/EmptyState';
import { PrimaryButton } from '@/src/components/PrimaryButton';
import { RequestCard } from '@/src/components/RequestCard';
import { OfflineBanner } from '@/src/components/ui/OfflineBanner';
import { useAuth } from '@/src/context/AuthContext';
import { useCachedApi } from '@/src/hooks/useCachedApi';
import { TAB_BAR_SCROLL_PADDING } from '@/src/navigation/layout';
import type { DocumentsStackParamList } from '@/src/navigation/types';
import api from '@/src/services/api';
import { accent, backgroundPrimary, textPrimary, textSecondary } from '@/src/theme/colors';
import { globalStyles } from '@/src/theme/styles';
import type { DocumentRequest, ListDocumentsApiResponse } from '@/src/types/document';
import { ownedDocumentRows } from '@/src/utils/documentWorkflow';

type Props = NativeStackScreenProps<DocumentsStackParamList, 'MyRequests'>;

function formatListDate(iso?: string): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) {
    return String(iso).replace('T', ' ').slice(0, 16);
  }
  return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
}

export function MyRequestsScreen({ navigation }: Props) {
  const { user, signOut } = useAuth();
  const userId = user?.id;
  const loader = useCallback(async (signal?: AbortSignal): Promise<DocumentRequest[]> => {
    if (!userId) throw new Error('No authenticated account.');
    const { data } = await api.get<ListDocumentsApiResponse>(`/document/user/${userId}`, { signal });
    const rows = data.success ? ownedDocumentRows(data.data?.requests, userId) : null;
    if (!rows) throw new Error('Could not load requests.');
    return rows;
  }, [userId]);
  const cached = useCachedApi(`requests:${userId}`, loader, (value) => userId ? ownedDocumentRows(value, userId) : null);
  const { loading, refreshing, error, offline } = cached;
  const requests = cached.data ?? [];
  const refreshRequests = cached.refresh;
  useFocusEffect(useCallback(() => { void refreshRequests(); }, [refreshRequests]));
  const onRefresh = () => { void cached.refresh(); };
  if (!user) {
    return (
      <View style={globalStyles.containerCentered}>
        <Text style={[globalStyles.hint, { color: textSecondary, marginBottom: 12, textAlign: 'center' }]}>
          Your session is missing. Log in again.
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
        data={requests}
        keyExtractor={(item, index) => String(item.id ?? index)}
        contentContainerStyle={requests.length === 0 ? styles.emptyGrow : styles.listPad}
        refreshControl={
          <RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={accent} />
        }
        ListHeaderComponent={
          <>
            <AppHeader title="My document requests" subtitle="Track your submitted documents." />
            <OfflineBanner visible={offline} />
            {error ? <Pressable accessibilityRole="button" onPress={onRefresh}><Text style={globalStyles.hint}>{error} Tap to retry.</Text></Pressable> : null}
          </>
        }
        ListEmptyComponent={<EmptyState icon="document-text-outline" message={error ? 'Requests could not be loaded' : 'No records yet'} />}
        renderItem={({ item }) => (
          <RequestCard
            title={item.document_type}
            subtitle={`${item.purpose} · ${formatListDate(item.created_at)}`}
            status={item.status}
            icon="document-text-outline"
          />
        )}
        ListFooterComponent={
          <PrimaryButton label="New request" onPress={() => navigation.navigate('RequestDocument')} style={{ marginTop: 8, marginBottom: 24 }} />
        }
      />
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: {
    flex: 1,
    backgroundColor: backgroundPrimary,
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
  rowTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
    marginBottom: 8,
  },
  itemTitle: {
    flex: 1,
    fontSize: 16,
    fontWeight: '700',
    color: textPrimary,
  },
  subtext: {
    fontSize: 14,
    color: textSecondary,
    lineHeight: 20,
    marginBottom: 8,
  },
  date: {
    fontSize: 12,
    color: textSecondary,
    opacity: 0.95,
  },
});
