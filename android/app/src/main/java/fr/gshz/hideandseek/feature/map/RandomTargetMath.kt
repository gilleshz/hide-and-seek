package fr.gshz.hideandseek.feature.map

import kotlin.math.PI
import kotlin.math.abs
import kotlin.math.asin
import kotlin.math.atan2
import kotlin.math.cos
import kotlin.math.sin

private const val EARTH_RADIUS_METERS = 6_371_000.0
private const val FULL_TURN = 360.0

/** How close counts as being there: about the accuracy of GPS in a street. */
internal const val TARGET_REACHED_METERS = 30.0

/** The point [meters] away from a start point on the initial bearing [bearingDegrees]. */
internal fun destinationPoint(lat: Double, lng: Double, meters: Double, bearingDegrees: Double): ZonePin {
    val angular = meters / EARTH_RADIUS_METERS
    val bearing = Math.toRadians(bearingDegrees)
    val latRad = Math.toRadians(lat)
    val targetLat = asin(sin(latRad) * cos(angular) + cos(latRad) * sin(angular) * cos(bearing))
    val targetLng = Math.toRadians(lng) + atan2(
        sin(bearing) * sin(angular) * cos(latRad),
        cos(angular) - sin(latRad) * sin(targetLat),
    )
    return ZonePin(Math.toDegrees(targetLat), Math.toDegrees(targetLng))
}

/** Initial bearing from one point to another, clockwise from north in [0, 360). */
internal fun bearingDegrees(fromLat: Double, fromLng: Double, toLat: Double, toLng: Double): Double {
    val lat1 = Math.toRadians(fromLat)
    val lat2 = Math.toRadians(toLat)
    val dLng = Math.toRadians(toLng - fromLng)
    val y = sin(dLng) * cos(lat2)
    val x = cos(lat1) * sin(lat2) - sin(lat1) * cos(lat2) * cos(dLng)
    return normalizeDegrees(atan2(y, x) * FULL_TURN / (2 * PI))
}

internal fun normalizeDegrees(degrees: Double): Double = (degrees % FULL_TURN + FULL_TURN) % FULL_TURN

/**
 * Magnetic heading from an Android rotation matrix (row-major, device to East/North/Up): where the top
 * edge points when the phone lies flat, where the back camera points when it is held up for a photo.
 * The two are blended by how flat the phone is, so tilting it never makes the needle jump.
 * [quarterTurns] is the display rotation, so that "top" means the top of the screen in landscape too.
 */
@Suppress("MagicNumber") // cells of the 3x3 matrix
internal fun headingDegrees(rotation: FloatArray, quarterTurns: Int = 0): Double {
    // The screen's top edge is the device's +Y, +X, -Y or -X axis (matrix column 1 or 0).
    val column = if (quarterTurns % 2 == 0) 1 else 0
    val sign = if (quarterTurns >= 2) -1 else 1
    val top = sign * abs(rotation[8])
    val east = rotation[column] * top - rotation[2]
    val north = rotation[column + 3] * top - rotation[5]
    return normalizeDegrees(Math.toDegrees(atan2(east.toDouble(), north.toDouble())))
}

/** Moves [from] a fraction of the way to [to] along the shorter arc. The result is not wrapped. */
internal fun smoothedDegrees(from: Double, to: Double, fraction: Double): Double =
    from + (normalizeDegrees(to - from + FULL_TURN / 2) - FULL_TURN / 2) * fraction
