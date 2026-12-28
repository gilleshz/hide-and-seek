package fr.gshz.hideandseek.feature.map

import android.util.Log
import fr.gshz.hideandseek.domain.model.MatchingCoordinate
import fr.gshz.hideandseek.domain.model.PhotoTarget
import fr.gshz.hideandseek.domain.model.QuestionCategory
import fr.gshz.hideandseek.domain.model.UsedOption
import fr.gshz.hideandseek.domain.model.WeatherMetric
import fr.gshz.hideandseek.domain.repository.QuestionRepository
import fr.gshz.hideandseek.feature.question.CUSTOM_RADAR_SENTINEL
import java.io.IOException
import kotlin.math.roundToInt
import retrofit2.HttpException

internal fun List<UsedOption>.hasMeters(category: QuestionCategory, meters: Int?): Boolean =
    meters != null && any { it.category == category && it.meters?.roundToInt() == meters }

internal fun List<UsedOption>.hasCustomRadius(): Boolean = any { it.custom }

internal fun List<UsedOption>.hasRadius(meters: Double): Boolean =
    if (meters == CUSTOM_RADAR_SENTINEL) hasCustomRadius() else hasMeters(QuestionCategory.Radar, meters.roundToInt())

internal fun List<UsedOption>.hasFeature(category: QuestionCategory, featureType: String?): Boolean =
    featureType != null &&
        any { it.category == category && it.featureType == featureType && !it.stationNameLength }

internal fun List<UsedOption>.hasTransitLine(): Boolean =
    any { it.category == QuestionCategory.Matching && it.transitLine }

internal fun List<UsedOption>.hasStationNameLength(): Boolean = any { it.stationNameLength }

internal fun List<UsedOption>.hasCoordinate(coordinate: MatchingCoordinate): Boolean =
    any { it.coordinate == coordinate.wireValue }

internal fun List<UsedOption>.hasSeaLevel(): Boolean = any { it.seaLevel }

internal fun List<UsedOption>.hasPhoto(target: PhotoTarget?): Boolean =
    target != null && any { it.category == QuestionCategory.Photos && it.photoTarget == target.wireValue }

internal fun List<UsedOption>.hasWeather(metric: WeatherMetric?): Boolean =
    metric != null && any { it.weatherMetric == metric.wireValue }

/** A chip can stay selected after its question was asked, so the ask buttons check it too. */
internal fun List<UsedOption>.hasSelection(state: SimulationState): Boolean = when (state.category) {
    QuestionCategory.Radar ->
        if (state.isCustomRadius) hasCustomRadius() else hasMeters(state.category, state.radiusMeters)
    QuestionCategory.Thermometer -> hasMeters(state.category, state.distanceMeters)
    QuestionCategory.Matching -> when {
        state.stationNameLengthSelected -> hasStationNameLength()
        state.coordinate != null -> hasCoordinate(state.coordinate)
        state.transitLineSelected -> hasTransitLine()
        else -> hasFeature(state.category, state.featureType)
    }
    QuestionCategory.Measuring ->
        if (state.seaLevelSelected) hasSeaLevel() else hasFeature(state.category, state.featureType)
    QuestionCategory.Tentacles -> hasFeature(state.category, state.featureType)
    QuestionCategory.Photos -> hasPhoto(state.photoTarget)
    QuestionCategory.Weather -> hasWeather(state.weatherMetric)
}

internal suspend fun fetchUsedOptions(
    repository: QuestionRepository,
    sessionEvents: MapSessionEvents,
): List<UsedOption> = try {
    repository.listUsedOptions(sessionEvents.gameUuid)
} catch (e: IOException) {
    Log.w("QuestionViewModel", "Failed to load the question catalog", e)
    emptyList()
} catch (e: HttpException) {
    sessionEvents.handleSessionExpiry(e)
    Log.w("QuestionViewModel", "Failed to load the question catalog", e)
    emptyList()
}
