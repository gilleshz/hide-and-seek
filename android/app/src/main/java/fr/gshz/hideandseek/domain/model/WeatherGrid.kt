package fr.gshz.hideandseek.domain.model

import kotlin.math.abs
import kotlin.math.roundToInt
import kotlin.math.sign

/** Readings on a [size] x [size] grid over the play area, row by row from the south-west corner. */
data class WeatherGrid(
    val south: Double,
    val west: Double,
    val north: Double,
    val east: Double,
    val size: Int,
    val values: List<Double>,
    val edition: Edition = Edition.Metric,
) {
    /** Same bilinear, edge-clamped, round-half-away-from-zero reading as the server's. */
    fun valueAt(latitude: Double, longitude: Double): Int {
        fun axis(value: Double, min: Double, max: Double): Pair<Int, Double> {
            val position = if (max > min) (value - min) / (max - min) * (size - 1) else 0.0
            val clamped = position.coerceIn(0.0, (size - 1).toDouble())
            val low = clamped.toInt().coerceAtMost(size - 2)
            return low to clamped - low
        }
        val (row, dy) = axis(latitude, south, north)
        val (col, dx) = axis(longitude, west, east)
        fun at(r: Int, c: Int) = values[r * size + c]
        val reading = at(row, col) * (1 - dy) * (1 - dx) + at(row, col + 1) * (1 - dy) * dx +
            at(row + 1, col) * dy * (1 - dx) + at(row + 1, col + 1) * dy * dx
        return (sign(reading) * abs(reading).roundToInt()).toInt()
    }
}
