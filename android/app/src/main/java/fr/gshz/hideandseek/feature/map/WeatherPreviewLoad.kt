package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.core.model.ErrorType
import fr.gshz.hideandseek.core.util.serverErrorArgs
import fr.gshz.hideandseek.core.util.serverErrorKey
import fr.gshz.hideandseek.core.util.toErrorType
import fr.gshz.hideandseek.domain.model.QuestionCategory
import fr.gshz.hideandseek.domain.model.WeatherGrid
import fr.gshz.hideandseek.domain.model.WeatherMetric
import java.io.IOException
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.collectLatest
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.flow.update
import retrofit2.HttpException

/**
 * Keeps the map overlay in step with the weather metric picked in the sheet: fetch its grid once,
 * then recolour it as the seeker moves.
 */
internal suspend fun MutableStateFlow<SimulationState?>.showWeatherOverlay(
    seeker: Flow<ZonePin?>,
    fetch: suspend (WeatherMetric) -> WeatherGrid?,
    onHttpError: suspend (HttpException) -> Unit,
) {
    map { state -> state?.takeIf { it.category == QuestionCategory.Weather }?.weatherMetric }
        .distinctUntilChanged()
        .collectLatest { metric ->
            if (metric == null) return@collectLatest
            update {
                it?.copy(weatherSpread = null, previewGeoJson = null, error = null, errorKey = null, errorArgs = null)
            }
            val grid = try {
                fetch(metric)
            } catch (_: IOException) {
                update { it?.copy(error = ErrorType.Network) }
                null
            } catch (e: HttpException) {
                onHttpError(e)
                update {
                    it?.copy(error = e.toErrorType(), errorKey = e.serverErrorKey(), errorArgs = e.serverErrorArgs())
                }
                null
            } ?: return@collectLatest
            seeker.collect { pin ->
                update {
                    it?.copy(weatherSpread = grid.spread(pin), previewGeoJson = weatherOverlayGeoJson(grid, metric))
                }
            }
        }
}
