import { Ionicons } from '@expo/vector-icons'
import type { BottomTabScreenProps } from '@react-navigation/bottom-tabs'
import { Alert, StyleSheet, Text, View } from 'react-native'

import { ServiceActionCard } from '@/src/components/services/ServiceActionCard'
import { ServiceScreenShell } from '@/src/components/services/ServiceScreenShell'
import { useVerificationAccess } from '@/src/hooks/useVerificationAccess'
import type { ResidentTabParamList, AuthenticatedStackParamList } from '@/src/navigation/types'
import type { NativeStackNavigationProp } from '@react-navigation/native-stack'
import { border, surface, textPrimary, textSecondary } from '@/src/theme/colors'

type Props = BottomTabScreenProps<ResidentTabParamList, 'ServicesTab'>

export function ServicesScreen({ navigation }: Props) {
  const { canRequestDocuments, canRequestAppointments, canFileComplaints, gateMessage } = useVerificationAccess()
  const needsVerification = () => Alert.alert('Verification required', gateMessage ?? 'Complete identity verification first.')

  return (
    <ServiceScreenShell>
      <Text style={styles.title}>Services</Text>
      <Text style={styles.subtitle}>How can we help you today?</Text>

      <View style={styles.list}>
        <ServiceActionCard
          icon="document-text"
          iconTint="#E3EEFD"
          iconColor="#1464D2"
          title="Request a Document"
          description="Apply for barangay certificates and clearances"
          onPress={() => canRequestDocuments ? navigation.navigate('DocumentsTab', { screen: 'RequestDocument' }) : needsVerification()}
        />
        <ServiceActionCard
          icon="calendar"
          iconTint="#DFF3E7"
          iconColor="#1F9D68"
          title="Book an Appointment"
          description="Schedule a visit to the barangay office"
          onPress={() => canRequestAppointments ? navigation.navigate('AppointmentsTab', { screen: 'Appointment' }) : needsVerification()}
        />
        <ServiceActionCard
          icon="warning"
          iconTint="#FDE9E9"
          iconColor="#D84A4A"
          title="File a Complaint"
          description="Report a community concern"
          onPress={() => canFileComplaints ? navigation.navigate('ComplaintsTab', { screen: 'Complaint' }) : needsVerification()}
        />
      </View>

      <Text style={styles.sectionTitle}>Your Services</Text>
      <ServiceActionCard icon="receipt-outline" iconTint="#E3EEFD" iconColor="#1464D2" title="Payment Records" description="View your server-confirmed payment records" onPress={() => navigation.getParent<NativeStackNavigationProp<AuthenticatedStackParamList>>()?.navigate('PaymentRecords')} />
      <ServiceActionCard icon="help-circle-outline" iconTint="#E3EEFD" iconColor="#1464D2" title="OroBot — Your Virtual Barangay Assistant" description="Ask about documents, prices, appointments and OroConnect services" onPress={() => navigation.getParent<NativeStackNavigationProp<AuthenticatedStackParamList>>()?.navigate('ServiceAssistant')} />
      <ServiceActionCard
        icon="clipboard-outline"
        iconTint="#E3EEFD"
        iconColor="#1464D2"
        title="Track Your Requests"
        description="View the status of your documents, appointments, and complaints"
        onPress={() => navigation.navigate('RequestsTab')}
      />

      <View style={styles.assistCard}>
        <View style={styles.assistIcon}>
          <Ionicons name="information" size={24} color="#1464D2" />
        </View>
        <View style={styles.assistCopy}>
          <Text style={styles.assistTitle}>Need assistance?</Text>
          <Text style={styles.assistText}>
            Visit the barangay office or check announcements for updated schedules.
          </Text>
        </View>
      </View>
    </ServiceScreenShell>
  )
}

const styles = StyleSheet.create({
  title: { color: textPrimary, fontSize: 24, fontWeight: '800' },
  subtitle: { color: textSecondary, fontSize: 14, lineHeight: 20, marginTop: 4 },
  list: { marginTop: 16 },
  sectionTitle: { color: textPrimary, fontSize: 18, fontWeight: '800', marginTop: 14, marginBottom: 10 },
  assistCard: {
    flexDirection: 'row',
    gap: 12,
    backgroundColor: surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: border,
    padding: 14,
    marginTop: 6,
    alignItems: 'flex-start',
  },
  assistIcon: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: '#E3EEFD',
    alignItems: 'center',
    justifyContent: 'center',
  },
  assistCopy: { flex: 1, minWidth: 0 },
  assistTitle: { color: textPrimary, fontSize: 14, fontWeight: '800' },
  assistText: { color: textSecondary, fontSize: 13, lineHeight: 18, marginTop: 3 },
})
