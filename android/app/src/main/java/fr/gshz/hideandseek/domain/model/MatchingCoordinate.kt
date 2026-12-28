package fr.gshz.hideandseek.domain.model

import androidx.annotation.StringRes
import fr.gshz.hideandseek.R

/** The degree bands an Expert matching question can compare. */
enum class MatchingCoordinate(val wireValue: String, @get:StringRes val labelRes: Int) {
    Latitude("latitude", R.string.matching_coordinate_latitude),
    Longitude("longitude", R.string.matching_coordinate_longitude),
}
