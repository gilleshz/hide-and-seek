package fr.gshz.hideandseek.feature.map

import android.content.Context
import android.hardware.GeomagneticField
import android.hardware.Sensor
import android.hardware.SensorEvent
import android.hardware.SensorEventListener
import android.hardware.SensorManager
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.KeyboardArrowUp
import androidx.compose.material3.Card
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.i18n.labelRes
import fr.gshz.hideandseek.core.ui.formatDistance
import fr.gshz.hideandseek.core.ui.theme.Spacing
import fr.gshz.hideandseek.domain.model.Compass
import fr.gshz.hideandseek.domain.model.RandomTarget
import fr.gshz.hideandseek.domain.model.Side

/** The hider's random photo spot, computed on this device from the hiders' own zone; never sent anywhere. */
internal fun randomTargetPin(uiState: MapUiState): ZonePin? {
    val target = uiState.outstandingQuestion?.randomTarget
    val zone = uiState.submittedZone
    if (uiState.side != Side.Hider || target == null || zone == null) return null
    return destinationPoint(zone.lat, zone.lng, target.distanceMeters.toDouble(), target.bearing.degrees)
}

@Composable
internal fun RandomTargetCard(uiState: MapUiState, modifier: Modifier = Modifier) {
    // A panel or sheet over the map takes this space back.
    val covered = uiState.simulation != null || uiState.poiBrowse != null || uiState.showZonePlacementPanel
    val pin = randomTargetPin(uiState).takeUnless { covered } ?: return
    val target: RandomTarget = uiState.outstandingQuestion?.randomTarget ?: return
    val self = uiState.markers.firstOrNull { it.isSelf }
    val heading = rememberHeading(pin)
    Card(modifier = modifier.padding(Spacing.sm)) {
        Column(modifier = Modifier.padding(Spacing.sm)) {
            Text(stringResource(R.string.random_target_title), style = MaterialTheme.typography.titleSmall)
            if (self != null) {
                val meters = haversineMeters(self.latitude, self.longitude, pin.latitude, pin.longitude)
                val bearing = bearingDegrees(self.latitude, self.longitude, pin.latitude, pin.longitude)
                Row(verticalAlignment = Alignment.CenterVertically) {
                    if (meters <= TARGET_REACHED_METERS) {
                        Text(stringResource(R.string.random_target_arrived))
                    } else {
                        // Relative to where the phone points; without a compass, map north is up.
                        Icon(
                            imageVector = Icons.Default.KeyboardArrowUp,
                            contentDescription = stringResource(R.string.random_target_arrow),
                            modifier = Modifier.size(Spacing.xl).rotate((bearing - (heading ?: 0.0)).toFloat()),
                        )
                        Spacer(Modifier.width(Spacing.xs))
                        Text(
                            stringResource(
                                R.string.random_target_distance,
                                formatDistance(meters, uiState.edition),
                                stringResource(Compass.nearest(bearing).labelRes()),
                            ),
                        )
                    }
                }
            }
            Text(stringResource(R.string.random_target_facing, stringResource(target.facing.labelRes())))
            HeadingLine(heading, target.facing)
            Text(
                stringResource(R.string.random_target_unreachable),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
        }
    }
}

@Composable
private fun HeadingLine(heading: Double?, facing: Compass) {
    val text = when {
        heading == null -> stringResource(R.string.random_target_no_compass)
        Compass.nearest(heading) == facing -> stringResource(R.string.random_target_heading_ok)
        else -> stringResource(R.string.random_target_heading, stringResource(Compass.nearest(heading).labelRes()))
    }
    Text(text)
}

/** True-north heading of the phone in degrees, or null while there is no compass reading. */
@Composable
private fun rememberHeading(at: ZonePin): Double? {
    val context = LocalContext.current
    val heading = remember { mutableStateOf<Double?>(null) }
    DisposableEffect(context, at) {
        val sensors = context.getSystemService(Context.SENSOR_SERVICE) as SensorManager
        val declination = GeomagneticField(
            at.latitude.toFloat(), at.longitude.toFloat(), 0f, System.currentTimeMillis(),
        ).declination
        val listener = object : SensorEventListener {
            private val rotation = FloatArray(ROTATION_MATRIX_SIZE)

            override fun onSensorChanged(event: SensorEvent) {
                SensorManager.getRotationMatrixFromVector(rotation, event.values)
                heading.value = normalizeDegrees(headingDegrees(rotation) + declination)
            }

            override fun onAccuracyChanged(sensor: Sensor?, accuracy: Int) = Unit
        }
        sensors.getDefaultSensor(Sensor.TYPE_ROTATION_VECTOR)?.let {
            sensors.registerListener(listener, it, SensorManager.SENSOR_DELAY_UI)
        }
        onDispose { sensors.unregisterListener(listener) }
    }
    return heading.value
}

private const val ROTATION_MATRIX_SIZE = 9
