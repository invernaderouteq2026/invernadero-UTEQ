/**
 * ============================================================================
 * ARCHIVO: src/components/home/TankLevelCard.tsx
 * PROPÓSITO: Tarjeta horizontal en Inicio para mostrar el nivel del tanque de
 *            agua medido por el sensor ultrasónico HC-SR04 (SENS-TANK-01), con
 *            indicador visual de estado crítico (<= 15 %) y navegación al detalle.
 * PROYECTO: Invernadero Inteligente UTEQ (LITIID003)
 * ============================================================================
 */
import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Badge, Card, IconBox, toneFromStatus } from '../common';
import { colors, ms, spacing, typography } from '../../theme';
import type { HomeData } from '../../types/home';

/** Etiquetas legibles según el nivel de alerta del tanque. */
const STATUS_LABEL = {
  normal: 'Seguro',
  warning: 'Nivel Bajo',
  critical: 'Crítico',
} as const;

type Props = HomeData['tank'] & {
  /** Acción opcional al tocar la tarjeta (ej. navegar a SensorDetalle). */
  onPress?: () => void;
};

/**
 * Renderiza el resumen de nivel de agua del tanque principal (HC-SR04).
 *
 * @param {Props} props Datos de lectura del tanque y manejador de toque opcional.
 * @returns {JSX.Element} Tarjeta horizontal interactiva.
 */
export function TankLevelCard({ label, sensor, value, unit, status, onPress }: Props) {
  const isAlert = status !== 'normal';

  const content = (
    <Card style={styles.card}>
      <IconBox
        name="waves"
        size={46}
        color={isAlert ? colors.danger : colors.primaryDark}
        background={isAlert ? colors.dangerBg : colors.surfaceSunken}
      />
      <View style={styles.texts}>
        <View style={styles.titleRow}>
          <Text style={[typography.bodySm, styles.title]} numberOfLines={1}>
            {label}
          </Text>
          <Badge label={STATUS_LABEL[status]} tone={toneFromStatus(status)} />
        </View>
        <Text style={[typography.caption, { color: colors.textMuted }]} numberOfLines={1}>
          {sensor}
        </Text>
      </View>
      <View style={styles.valueRow}>
        <Text style={[typography.display, styles.value, isAlert && { color: colors.dangerStrong }]}>{value}</Text>
        <Text style={[typography.unit, { color: isAlert ? colors.danger : colors.textSecondary }]}>{unit}</Text>
      </View>
    </Card>
  );

  // Si recibe onPress, envolver en Pressable para abrir el detalle de SENS-TANK-01.
  if (!onPress) return content;

  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => pressed && styles.pressed}
      accessibilityRole="button"
      accessibilityLabel={`${label}: ${value} ${unit}, ${STATUS_LABEL[status]}`}
    >
      {content}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: spacing.md, paddingVertical: spacing.lg },
  pressed: { opacity: 0.85 },
  texts: { flex: 1, minWidth: 0, gap: spacing.xxs },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm, flexWrap: 'wrap' },
  title: { color: colors.textPrimary, fontWeight: '500' },
  valueRow: { flexDirection: 'row', alignItems: 'baseline', gap: 2 },
  value: { color: colors.textPrimary, fontSize: ms(30) },
});
