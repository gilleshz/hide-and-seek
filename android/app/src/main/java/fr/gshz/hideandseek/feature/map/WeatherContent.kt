package fr.gshz.hideandseek.feature.map

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.res.stringResource
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.core.ui.theme.Spacing
import fr.gshz.hideandseek.domain.model.UsedOption
import fr.gshz.hideandseek.domain.model.WeatherMetric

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

private fun WeatherMetric.labelRes(): Int = when (this) {
    WeatherMetric.Temperature -> R.string.weather_metric_temperature
    WeatherMetric.Humidity -> R.string.weather_metric_humidity
    WeatherMetric.Wind -> R.string.weather_metric_wind
    WeatherMetric.AirQuality -> R.string.weather_metric_air_quality
    WeatherMetric.RainChance -> R.string.weather_metric_rain_chance
}
