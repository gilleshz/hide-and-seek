package fr.gshz.hideandseek.feature.map

import android.content.Context
import android.hardware.GeomagneticField
import android.hardware.Sensor
import android.hardware.SensorEvent
import android.hardware.SensorEventListener
import android.hardware.SensorManager
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Explore
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.material3.rememberModalBottomSheetState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.State
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.drawscope.rotate
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextMeasurer
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextAlign
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.ui.theme.Spacing

private val NorthRed = Color(0xFFD32F2F)

/** A compass the player reads themselves: the dial turns so its N keeps pointing north. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
internal fun CompassFab(uiState: MapUiState) {
    var open by rememberSaveable { mutableStateOf(false) }
    FloatingActionButton(onClick = { open = true }) {
        Icon(Icons.Filled.Explore, contentDescription = stringResource(R.string.compass_title))
    }
    if (!open) return
    ModalBottomSheet(
        onDismissRequest = { open = false },
        sheetState = rememberModalBottomSheetState(skipPartiallyExpanded = true),
    ) {
        val self = uiState.markers.firstOrNull { it.isSelf }
        val compass = rememberCompass(self?.latitude, self?.longitude)
        Column(
            modifier = Modifier.fillMaxWidth().padding(Spacing.lg),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(Spacing.md),
        ) {
            if (!compass.available) {
                Text(stringResource(R.string.compass_unavailable))
                return@Column
            }
            // Takes what height the texts leave, so the whole dial stays on screen in landscape.
            CompassDial(compass.heading, Modifier.weight(1f, fill = false).aspectRatio(1f))
            if (compass.unreliable.value) {
                Text(
                    stringResource(R.string.compass_calibrate),
                    color = MaterialTheme.colorScheme.error,
                    textAlign = TextAlign.Center,
                )
            }
            Text(
                stringResource(R.string.compass_hint),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                textAlign = TextAlign.Center,
            )
        }
    }
}

@Composable
private fun CompassDial(heading: State<Double>, modifier: Modifier) {
    val measurer = rememberTextMeasurer()
    val letters = listOf(
        R.string.compass_letter_n,
        R.string.compass_letter_e,
        R.string.compass_letter_s,
        R.string.compass_letter_w,
    ).map { stringResource(it) }
    val face = MaterialTheme.colorScheme.surface
    val ink = MaterialTheme.colorScheme.onSurface
    val rim = MaterialTheme.colorScheme.outline
    val accent = MaterialTheme.colorScheme.primary
    val description = stringResource(R.string.compass_title)
    Canvas(modifier.semantics { contentDescription = description }) {
        val radius = size.minDimension / 2 * DIAL_RADIUS
        drawCircle(face, radius)
        drawCircle(rim, radius, style = Stroke(radius * RIM_WIDTH))
        rotate(-heading.value.toFloat()) {
            drawScale(measurer, letters, radius, ink)
            drawNeedle(radius, rim)
        }
        drawCircle(ink, radius * HUB_RADIUS)
        // The fixed sight line: where the player is facing.
        drawLine(
            accent,
            Offset(center.x, center.y - radius * SIGHT_OUTER),
            Offset(center.x, center.y - radius * SIGHT_INNER),
            strokeWidth = radius * SIGHT_WIDTH,
        )
    }
}

private fun DrawScope.drawScale(measurer: TextMeasurer, letters: List<String>, radius: Float, ink: Color) {
    for (degrees in 0 until FULL_CIRCLE step TICK_STEP) {
        val major = degrees % LABEL_STEP == 0
        rotate(degrees.toFloat()) {
            drawLine(
                ink,
                Offset(center.x, center.y - radius * TICK_OUTER),
                Offset(center.x, center.y - radius * if (major) MAJOR_TICK_INNER else MINOR_TICK_INNER),
                strokeWidth = radius * if (major) MAJOR_TICK_WIDTH else MINOR_TICK_WIDTH,
            )
            val cardinal = degrees % QUARTER == 0
            if (major) {
                val label = if (cardinal) letters[degrees / QUARTER] else degrees.toString()
                val style = TextStyle(
                    color = if (degrees == 0) NorthRed else ink,
                    fontSize = (radius * if (cardinal) LETTER_SIZE else NUMBER_SIZE).toSp(),
                    fontWeight = if (cardinal) FontWeight.Bold else FontWeight.Normal,
                )
                val text = measurer.measure(label, style)
                drawText(text, topLeft = Offset(center.x - text.size.width / 2f, center.y - radius * LABEL_RADIUS))
            }
        }
    }
}

private fun DrawScope.drawNeedle(radius: Float, south: Color) {
    fun half(tip: Float, color: Color) = drawPath(
        Path().apply {
            moveTo(center.x, center.y + tip)
            lineTo(center.x - radius * NEEDLE_WIDTH, center.y)
            lineTo(center.x + radius * NEEDLE_WIDTH, center.y)
            close()
        },
        color,
    )
    half(-radius * NEEDLE_LENGTH, NorthRed)
    half(radius * NEEDLE_LENGTH, south)
}

private class CompassReading(
    val available: Boolean,
    val heading: State<Double>,
    val unreliable: State<Boolean>,
)

/** Smoothed true-north heading of the phone; [lat] and [lng] only correct the magnetic declination. */
@Composable
private fun rememberCompass(lat: Double?, lng: Double?): CompassReading {
    val context = LocalContext.current
    val view = LocalView.current
    val sensors = remember(context) { context.getSystemService(Context.SENSOR_SERVICE) as SensorManager }
    val sensor = remember(sensors) { sensors.getDefaultSensor(Sensor.TYPE_ROTATION_VECTOR) }
    val heading = remember { mutableStateOf(0.0) }
    val unreliable = remember { mutableStateOf(false) }
    val declination = remember(lat, lng) {
        if (lat == null || lng == null) {
            0f
        } else {
            GeomagneticField(lat.toFloat(), lng.toFloat(), 0f, System.currentTimeMillis()).declination
        }
    }
    DisposableEffect(sensor, declination) {
        val listener = object : SensorEventListener {
            private val rotation = FloatArray(ROTATION_MATRIX_SIZE)
            private var started = false

            override fun onSensorChanged(event: SensorEvent) {
                SensorManager.getRotationMatrixFromVector(rotation, event.values)
                val reading = headingDegrees(rotation, view.display?.rotation ?: 0) + declination
                // The first reading is taken whole, so the dial does not swing round from north on opening.
                heading.value = smoothedDegrees(heading.value, reading, if (started) SMOOTHING else 1.0)
                started = true
            }

            override fun onAccuracyChanged(changed: Sensor?, accuracy: Int) {
                unreliable.value = accuracy <= SensorManager.SENSOR_STATUS_ACCURACY_LOW
            }
        }
        sensor?.let { sensors.registerListener(listener, it, SensorManager.SENSOR_DELAY_GAME) }
        onDispose { sensors.unregisterListener(listener) }
    }
    return CompassReading(sensor != null, heading, unreliable)
}

private const val ROTATION_MATRIX_SIZE = 9

/** Share of each new reading taken in: low enough to stop the jitter, high enough to follow a turn. */
private const val SMOOTHING = 0.12
private const val FULL_CIRCLE = 360
private const val QUARTER = 90
private const val TICK_STEP = 5
private const val LABEL_STEP = 30

// Proportions of the dial radius.
private const val DIAL_RADIUS = 0.92f
private const val RIM_WIDTH = 0.04f
private const val HUB_RADIUS = 0.04f
private const val SIGHT_OUTER = 1.08f
private const val SIGHT_INNER = 0.82f
private const val SIGHT_WIDTH = 0.025f
private const val TICK_OUTER = 0.95f
private const val MAJOR_TICK_INNER = 0.85f
private const val MINOR_TICK_INNER = 0.9f
private const val MAJOR_TICK_WIDTH = 0.012f
private const val MINOR_TICK_WIDTH = 0.005f
private const val LABEL_RADIUS = 0.82f
private const val LETTER_SIZE = 0.16f
private const val NUMBER_SIZE = 0.08f
private const val NEEDLE_LENGTH = 0.5f
private const val NEEDLE_WIDTH = 0.07f
