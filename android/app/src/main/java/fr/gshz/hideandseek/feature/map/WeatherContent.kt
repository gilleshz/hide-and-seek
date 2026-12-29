package fr.gshz.hideandseek.feature.map

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.Row
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.ui.theme.Spacing
import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.UsedOption
import fr.gshz.hideandseek.domain.model.WeatherMetric
import kotlin.math.roundToInt

@OptIn(ExperimentalLayoutApi::class)
@Composable
internal fun WeatherContent(
    selected: WeatherMetric?,
    usedOptions: List<UsedOption>,
    onSelect: (WeatherMetric) -> Unit,
) {
    FlowRow(horizontalArrangement = Arrangement.spacedBy(Spacing.xs)) {
        WeatherMetric.entries.forEach { metric ->
            FilterChip(
                selected = metric == selected,
                enabled = !usedOptions.hasWeather(metric),
                onClick = { onSelect(metric) },
                label = { Text(stringResource(metric.labelRes())) },
            )
        }
    }
}

/** Explains the map colours, and says which of the three answers can happen at all. */
@Composable
internal fun WeatherLegend(state: SimulationState, edition: Edition) {
    val metric = state.weatherMetric ?: return
    val spread = state.weatherSpread
    if (spread == null) {
        if (state.error == null) InstructionText(stringResource(R.string.weather_preview_loading))
        return
    }
    val format = { value: Int -> formatWeather(value, metric, edition) }
    Column(verticalArrangement = Arrangement.spacedBy(Spacing.xs)) {
        InstructionText(stringResource(R.string.weather_legend_range, format(spread.min), format(spread.max)))
        ScaleBar(weatherScale(metric, edition), format)
        val own = spread.own ?: return@Column
        InstructionText(stringResource(R.string.weather_legend_same, format(own)))
        if (spread.min >= own) InstructionText(stringResource(R.string.weather_legend_lower_none))
        if (spread.max <= own) InstructionText(stringResource(R.string.weather_legend_higher_none))
    }
}

@Composable
private fun ScaleBar(scale: WeatherScale, format: (Int) -> String) {
    fun along(step: Int, steps: Int) = scale.min + (scale.max - scale.min) * step / steps
    val colors = (0..GRADIENT_STEPS).map {
        Color(OPAQUE or scale.colorAt(along(it, GRADIENT_STEPS)))
    }
    Box(Modifier.fillMaxWidth().height(BAR_HEIGHT).background(Brush.horizontalGradient(colors)))
    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
        repeat(TICKS + 1) { InstructionText(format(along(it, TICKS).roundToInt())) }
    }
}

@Composable
private fun InstructionText(text: String) {
    Text(text = text, style = MaterialTheme.typography.bodySmall)
}

private val BAR_HEIGHT = 10.dp
private const val GRADIENT_STEPS = 20
private const val TICKS = 4
private const val OPAQUE = 0xFF000000.toInt()

private fun WeatherMetric.labelRes(): Int = when (this) {
    WeatherMetric.Temperature -> R.string.weather_metric_temperature
    WeatherMetric.Humidity -> R.string.weather_metric_humidity
    WeatherMetric.Wind -> R.string.weather_metric_wind
    WeatherMetric.AirQuality -> R.string.weather_metric_air_quality
    WeatherMetric.RainChance -> R.string.weather_metric_rain_chance
}
